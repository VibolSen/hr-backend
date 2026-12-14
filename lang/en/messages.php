<?php

return [
    'auth' => [
        'invalid_credentials' => 'Invalid email or password.',
        'account_inactive' => 'Your account is currently inactive. Please contact HR.',
        'login_success' => 'Logged in successfully.',
        'logout_success' => 'Logged out successfully.',
        'register_success' => 'Account registered successfully.',
        'mfa_required' => 'Multi-factor authentication code is required.',
        'mfa_invalid' => 'Invalid authentication code.',
        'mfa_enabled' => 'Multi-factor authentication has been enabled.',
        'mfa_disabled' => 'Multi-factor authentication has been disabled.',
        'sso_not_configured' => 'This SSO provider is not enabled.',
        'unauthorized' => 'You do not have permission to perform this action.',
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
    'leave' => [
        'insufficient_balance' => 'Insufficient leave balance for this request.',
        'overlap_detected' => 'You already have a leave request overlapping these dates.',
        'approved' => 'Leave request approved successfully.',
        'rejected' => 'Leave request rejected.',
        'cancelled' => 'Leave request cancelled.',
        'accrual_completed' => 'Leave accrual completed successfully.',
    ],
    'ess' => [
        'profile_request_submitted' => 'Profile update request submitted for HR review.',
        'profile_request_approved' => 'Profile update request approved and applied.',
        'profile_request_rejected' => 'Profile update request rejected.',
        'policy_acknowledged' => 'Policy acknowledged successfully.',
        'ticket_created' => 'Support ticket created successfully.',
    ],
    'import' => [
        'completed' => 'Employee bulk import completed.',
    ],
];
