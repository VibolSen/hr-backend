<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    public function channels(Request $request): JsonResponse
    {
        $user = $request->user();

        // Ensure user is a member of all company-wide channels
        $companyChannelIds = ChatChannel::where('type', 'company')->pluck('id')->all();
        if (! empty($companyChannelIds)) {
            $user->belongsToMany(ChatChannel::class, 'chat_channel_members', 'user_id', 'channel_id')
                ->syncWithoutDetaching($companyChannelIds);
        }

        $channels = ChatChannel::with([
            'members:id,name,email,avatar_path',
            'messages' => fn ($q) => $q->latest()->limit(1)->with('user:id,name'),
        ])
            ->where(function ($q) use ($user) {
                $q->where('type', 'company')
                    ->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id));
            })
            ->orderByRaw("CASE type WHEN 'company' THEN 1 WHEN 'department' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get()
            ->map(function (ChatChannel $ch) use ($user) {
                $member = $ch->members->firstWhere('id', $user->id);
                $lastRead = $member?->pivot?->last_read_at;
                $unread = $ch->messages()
                    ->where('user_id', '!=', $user->id)
                    ->when($lastRead, fn ($q) => $q->where('created_at', '>', $lastRead))
                    ->count();

                $displayName = $ch->name;
                if ($ch->type === 'direct') {
                    $other = $ch->members->firstWhere('id', '!=', $user->id);
                    if ($other) {
                        $displayName = $other->name;
                    }
                }

                $latest = $ch->messages->first();

                return [
                    'id' => $ch->id,
                    'name' => $displayName,
                    'slug' => $ch->slug,
                    'type' => $ch->type,
                    'description' => $ch->description,
                    'members_count' => $ch->members->count(),
                    'unread_count' => $unread,
                    'latest_message' => $latest ? [
                        'body' => $latest->body ?: $latest->attachment_name,
                        'sender' => $latest->user?->name,
                        'created_at' => $latest->created_at?->toIso8601String(),
                    ] : null,
                ];
            });

        $colleagues = User::where('status', 'active')
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'avatar_path']);

        return response()->json([
            'data' => $channels,
            'colleagues' => $colleagues,
        ]);
    }

    public function storeChannel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['sometimes', 'in:company,department'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        $baseSlug = Str::slug($validated['name']) ?: 'channel';
        $slug = $baseSlug;
        if (ChatChannel::where('slug', $slug)->exists()) {
            $slug .= '-' . strtolower(Str::random(4));
        }

        $channel = ChatChannel::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'type' => $validated['type'] ?? 'company',
            'description' => $validated['description'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        $memberIds = ($channel->type === 'company')
            ? User::where('status', 'active')->pluck('id')->all()
            : [$request->user()->id];
        $channel->members()->syncWithoutDetaching($memberIds);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $channel], 201);
    }

    public function startDirect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $me = $request->user();
        $targetId = (int) $validated['target_user_id'];
        if ($targetId === $me->id) {
            return response()->json(['message' => __('messages.crud.validation_failed')], 422);
        }

        $ids = [$me->id, $targetId];
        sort($ids);
        $slug = "dm-{$ids[0]}-{$ids[1]}";

        $targetUser = User::findOrFail($targetId);
        $channel = ChatChannel::firstOrCreate(
            ['slug' => $slug],
            [
                'name' => "{$me->name} & {$targetUser->name}",
                'type' => 'direct',
                'created_by' => $me->id,
            ]
        );
        $channel->members()->syncWithoutDetaching([$me->id, $targetId]);

        return response()->json(['data' => $channel], 201);
    }

    public function messages(Request $request, ChatChannel $chatChannel): JsonResponse
    {
        $user = $request->user();
        $this->authorizeChannelAccess($chatChannel, $user);

        // Mark channel as read for this user
        $chatChannel->members()->syncWithoutDetaching([
            $user->id => ['last_read_at' => now()],
        ]);

        $messages = $chatChannel->messages()
            ->with('user:id,name,email,avatar_path')
            ->orderBy('created_at')
            ->limit(150)
            ->get()
            ->map(fn (ChatMessage $m) => [
                'id' => $m->id,
                'channel_id' => $m->channel_id,
                'user_id' => $m->user_id,
                'body' => $m->body,
                'attachment_name' => $m->attachment_name,
                'has_attachment' => ! empty($m->attachment_path),
                'created_at' => $m->created_at?->toIso8601String(),
                'user' => $m->user ? [
                    'id' => $m->user->id,
                    'name' => $m->user->name,
                    'avatar_url' => $m->user->avatar_url,
                ] : null,
            ]);

        return response()->json(['data' => $messages]);
    }

    public function sendMessage(Request $request, ChatChannel $chatChannel): JsonResponse
    {
        $user = $request->user();
        $this->authorizeChannelAccess($chatChannel, $user);

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,webp', 'max:5120'],
        ]);

        if (empty(trim((string) ($validated['body'] ?? ''))) && ! $request->hasFile('attachment')) {
            return response()->json(['message' => __('messages.crud.validation_failed')], 422);
        }

        $path = null;
        $origName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $origName = $file->getClientOriginalName();
            $path = $file->store("chat/{$chatChannel->id}", config('filesystems.default'));
        }

        $msg = ChatMessage::create([
            'channel_id' => $chatChannel->id,
            'user_id' => $user->id,
            'body' => trim((string) ($validated['body'] ?? '')) ?: null,
            'attachment_path' => $path,
            'attachment_name' => $origName,
        ]);

        $chatChannel->members()->syncWithoutDetaching([
            $user->id => ['last_read_at' => now()],
        ]);

        // Notify DM recipient via in-app notification
        if ($chatChannel->type === 'direct') {
            $recipient = $chatChannel->members()->where('users.id', '!=', $user->id)->first();
            if ($recipient) {
                AppNotification::create([
                    'user_id' => $recipient->id,
                    'channel' => 'in_app',
                    'title_en' => "New message from {$user->name}",
                    'title_km' => "សារថ្មីពី {$user->name}",
                    'body_en' => Str::limit((string) ($msg->body ?: $msg->attachment_name), 100),
                    'body_km' => Str::limit((string) ($msg->body ?: $msg->attachment_name), 100),
                    'action_url' => '/chat',
                ]);
            }
        }

        $msg->load('user:id,name,email,avatar_path');

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => [
                'id' => $msg->id,
                'channel_id' => $msg->channel_id,
                'user_id' => $msg->user_id,
                'body' => $msg->body,
                'attachment_name' => $msg->attachment_name,
                'has_attachment' => ! empty($msg->attachment_path),
                'created_at' => $msg->created_at?->toIso8601String(),
                'user' => [
                    'id' => $msg->user->id,
                    'name' => $msg->user->name,
                    'avatar_url' => $msg->user->avatar_url,
                ],
            ],
        ], 201);
    }

    public function destroyMessage(Request $request, ChatMessage $chatMessage): JsonResponse
    {
        $user = $request->user();
        if ($chatMessage->user_id !== $user->id && ! $user->hasPermission('ess.manage')) {
            return response()->json(['message' => __('messages.auth.forbidden')], 403);
        }

        if ($chatMessage->attachment_path) {
            Storage::disk(config('filesystems.default'))->delete($chatMessage->attachment_path);
        }
        $chatMessage->delete();

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function downloadAttachment(Request $request, ChatMessage $chatMessage): Response|JsonResponse
    {
        $chatMessage->loadMissing('channel');
        $this->authorizeChannelAccess($chatMessage->channel, $request->user());

        $disk = Storage::disk(config('filesystems.default'));
        if (! $chatMessage->attachment_path || ! $disk->exists($chatMessage->attachment_path)) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        $contents = $disk->get($chatMessage->attachment_path);
        $mime = $disk->mimeType($chatMessage->attachment_path) ?: 'application/octet-stream';
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($chatMessage->attachment_name ?: 'attachment'));

        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => "{$disposition}; filename=\"{$safeName}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeChannelAccess(ChatChannel $channel, User $user): void
    {
        if ($channel->type === 'company') {
            return;
        }
        $isMember = $channel->members()->where('users.id', $user->id)->exists();
        abort_unless($isMember, 403, __('messages.auth.forbidden'));
    }
}
