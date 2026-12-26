<?php

return [
    'auth' => [
        'invalid_credentials' => 'Invalid email or password.',
        'account_inactive' => 'Your account is currently inactive. Please contact HR.',
        'account_locked' => 'Account temporarily locked due to too many failed login attempts. Please try again later.',
        'login_success' => 'Logged in successfully.',
        'logout_success' => 'Logged out successfully.',
        'register_success' => 'Account registered successfully.',
        'mfa_required' => 'Multi-factor authentication code is required.',
        'mfa_invalid' => 'Invalid authentication code.',
        'mfa_enabled' => 'Multi-factor authentication has been enabled.',
        'mfa_disabled' => 'Multi-factor authentication has been disabled.',
        'sso_not_configured' => 'This SSO provider is not enabled.',
        'unauthorized' => 'You do not have permission to perform this action.',
        'reset_link_sent' => 'If an account matches that email, password reset instructions have been issued.',
        'reset_token_invalid' => 'Invalid or expired password reset token.',
        'password_reset_success' => 'Your password has been reset. You may now sign in.',
    ],
    'careers' => [
        'applied' => 'Your application has been submitted successfully.',
        'posting_closed' => 'This job posting is no longer accepting applications.',
    ],
    'locale' => [
        'updated' => 'Language preference updated successfully.',
    ],
    'crud' => [
        'created' => 'Record created successfully.',
        'updated' => 'Record updated successfully.',
        'deleted' => 'Record deleted successfully.',
        'not_found' => 'Requested record was not found.',
    ],
    'import' => [
        'completed' => 'Employee bulk import completed.',
    ],
    'employee' => [
        'not_linked' => 'Employee profile is not linked to this user account.',
    ],
    'attendance' => [
        'no_clock_in' => 'No active clock-in record found for today.',
    ],
    'document' => [
        'already_signed' => 'This document has already been signed.',
    ],
    'rbac' => [
        'system_role_protected' => 'System roles cannot be deleted.',
        'cannot_delete_self' => 'You cannot delete your own account.',
        'cannot_deactivate_self' => 'You cannot deactivate your own account.',
    ],
    'leave' => [
        'insufficient_balance' => 'Insufficient leave balance for this request.',
        'overlap_detected' => 'You already have a leave request overlapping these dates.',
        'approved' => 'Leave request approved successfully.',
        'rejected' => 'Leave request rejected.',
        'cancelled' => 'Leave request cancelled.',
        'accrual_completed' => 'Leave accrual completed successfully.',
        'already_finalized' => 'This leave request is already finalized.',
        'only_pending_cancel' => 'Only pending leave requests can be cancelled.',
    ],
    'ess' => [
        'profile_request_submitted' => 'Profile update request submitted for HR review.',
        'profile_request_approved' => 'Profile update request approved and applied.',
        'profile_request_rejected' => 'Profile update request rejected.',
        'policy_acknowledged' => 'Policy acknowledged successfully.',
        'ticket_created' => 'Support ticket created successfully.',
        'no_editable_fields' => 'No editable profile fields were provided.',
        'already_reviewed' => 'This request has already been reviewed.',
    ],
    'profile' => [
        'updated' => 'Profile updated successfully.',
        'avatar_uploaded' => 'Profile photo uploaded successfully.',
        'avatar_removed' => 'Profile photo removed successfully.',
        'password_changed' => 'Password updated successfully.',
        'current_password_invalid' => 'Your current password is incorrect.',
        'session_revoked' => 'Session revoked successfully.',
        'contact_added' => 'Emergency contact added successfully.',
        'contact_deleted' => 'Emergency contact removed successfully.',
    ],
];
