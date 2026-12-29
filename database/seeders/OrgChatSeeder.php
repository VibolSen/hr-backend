<?php

namespace Database\Seeders;

use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrgChatSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->first() ?? User::first();
        $allUserIds = User::pluck('id')->all();

        $general = ChatChannel::firstOrCreate(
            ['slug' => 'general'],
            [
                'name' => 'General',
                'type' => 'company',
                'created_by' => $admin?->id,
                'description' => 'Company-wide announcements and everyday team updates',
            ]
        );
        $general->members()->syncWithoutDetaching($allUserIds);

        if ($general->messages()->count() === 0 && $admin) {
            ChatMessage::create([
                'channel_id' => $general->id,
                'user_id' => $admin->id,
                'body' => 'Welcome to Organization Chat! Use channels for department discussions or start a Direct Message with any colleague.',
            ]);
        }

        $hrUpdates = ChatChannel::firstOrCreate(
            ['slug' => 'hr-updates'],
            [
                'name' => 'HR & People',
                'type' => 'company',
                'created_by' => $admin?->id,
                'description' => 'HR policies, leave reminders, benefits, and company events',
            ]
        );
        $hrUpdates->members()->syncWithoutDetaching($allUserIds);

        foreach (Department::all() as $dept) {
            $slug = 'dept-' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $dept->code));
            $ch = ChatChannel::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $dept->name,
                    'type' => 'department',
                    'department_id' => $dept->id,
                    'created_by' => $admin?->id,
                    'description' => "{$dept->name} department channel",
                ]
            );
            $ch->members()->syncWithoutDetaching($allUserIds);
        }
    }
}
