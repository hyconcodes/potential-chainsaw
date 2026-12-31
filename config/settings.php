<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | All settings are read through the SettingsService and cached under this
    | key. Bump the version suffix when the definition shape changes.
    |
    */

    'cache_key' => 'barnee.settings.v1',

    /*
    |--------------------------------------------------------------------------
    | Groups
    |--------------------------------------------------------------------------
    |
    | Used by the admin Settings screen to group fields into cards.
    |
    */

    'groups' => [

        'app' => [
            'label' => 'Brand',
            'description' => 'The public name used across the app and the installed PWA.',
        ],

        'coins' => [
            'label' => 'Coins and messages',
            'description' => 'What members pay for chat messages. Crush prices live on the Crush types page.',
        ],

        'transfers' => [
            'label' => 'Transfers',
            'description' => 'Limits and fees when members send coins by username.',
        ],

        'withdrawals' => [
            'label' => 'Withdrawals',
            'description' => 'Cash-out rules. Keep withdrawals off until a coin-to-naira rate is agreed.',
        ],

        'media' => [
            'label' => 'Media limits',
            'description' => 'Upload caps for profile photos and videos.',
        ],

        'discovery' => [
            'label' => 'Discovery',
            'description' => 'How many profiles load per page in the grid.',
        ],

        'social' => [
            'label' => 'Social',
            'description' => 'Post and comment limits and how many posts load per feed page.',
        ],

        'campus' => [
            'label' => 'Campus verification',
            'description' => 'Prompt members to verify an institutional email. Manage allowed domains on the Campus domains page.',
        ],

        'crushes' => [
            'label' => 'Crushes',
            'description' => 'How often members can send Crushes and how long a declined pair must wait.',
        ],

        'security' => [
            'label' => 'Security',
            'description' => 'How often members can send chat messages and change security details.',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Definitions
    |--------------------------------------------------------------------------
    |
    | The admin-editable settings. Types drive casting in the service and the
    | input rendered on the Settings screen. Defaults are seeded once and are
    | only used until the admin changes a value.
    |
    */

    'definitions' => [

        'app_name' => [
            'group' => 'app',
            'label' => 'App name',
            'type' => 'string',
            'default' => env('APP_NAME', 'Barnee'),
            'rules' => ['required', 'string', 'max:30'],
            'help' => 'Shown in the interface, the PWA manifest and the install prompt.',
        ],

        'message_cost_coins' => [
            'group' => 'coins',
            'label' => 'Message cost',
            'type' => 'int',
            'default' => 3,
            'rules' => ['required', 'integer', 'min:0', 'max:100000'],
            'help' => 'Coins charged to the sender for each chat message.',
        ],

        'transfer_fee_percent' => [
            'group' => 'transfers',
            'label' => 'Transfer fee',
            'type' => 'int',
            'default' => 2,
            'rules' => ['required', 'integer', 'min:0', 'max:100'],
            'help' => 'Percentage of the amount, paid by the sender on top.',
        ],

        'transfer_max_amount' => [
            'group' => 'transfers',
            'label' => 'Maximum transfer',
            'type' => 'int',
            'default' => 500,
            'rules' => ['required', 'integer', 'min:0', 'max:1000000'],
            'help' => 'Largest single transfer in coins.',
        ],

        'transfer_daily_limit' => [
            'group' => 'transfers',
            'label' => 'Daily transfer limit',
            'type' => 'int',
            'default' => null,
            'nullable' => true,
            'rules' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'help' => 'Leave empty for no daily cap.',
        ],

        'transfer_keeps_bucket' => [
            'group' => 'transfers',
            'label' => 'Keep origin bucket',
            'type' => 'bool',
            'default' => true,
            'rules' => ['boolean'],
            'help' => 'When on, transferred coins stay purchased or earned as they were.',
        ],

        'withdraw_enabled' => [
            'group' => 'withdrawals',
            'label' => 'Withdrawals enabled',
            'type' => 'bool',
            'default' => false,
            'rules' => ['boolean'],
            'help' => 'Turn on only after legal checks and a coin-to-naira rate are agreed.',
        ],

        'withdraw_min_coins' => [
            'group' => 'withdrawals',
            'label' => 'Minimum withdrawal',
            'type' => 'int',
            'default' => 200,
            'rules' => ['required', 'integer', 'min:0', 'max:1000000'],
            'help' => 'Smallest amount of earned coins a member can cash out.',
        ],

        'withdraw_fee_percent' => [
            'group' => 'withdrawals',
            'label' => 'Withdrawal fee',
            'type' => 'int',
            'default' => 0,
            'rules' => ['required', 'integer', 'min:0', 'max:100'],
            'help' => 'Percentage taken from each withdrawal.',
        ],

        'coin_to_naira_rate' => [
            'group' => 'withdrawals',
            'label' => 'Coin to naira rate',
            'type' => 'float',
            'default' => null,
            'nullable' => true,
            'rules' => ['nullable', 'numeric', 'min:0'],
            'help' => 'Naira paid per coin. While empty, withdrawals stay unusable. Not decided yet.',
            'placeholder' => true,
        ],

        'max_photos' => [
            'group' => 'media',
            'label' => 'Photos per profile',
            'type' => 'int',
            'default' => 6,
            'rules' => ['required', 'integer', 'min:1', 'max:20'],
            'help' => 'Maximum photos a member can upload.',
        ],

        'max_videos' => [
            'group' => 'media',
            'label' => 'Videos per profile',
            'type' => 'int',
            'default' => 2,
            'rules' => ['required', 'integer', 'min:0', 'max:10'],
            'help' => 'Maximum videos a member can upload.',
        ],

        'max_photo_mb' => [
            'group' => 'media',
            'label' => 'Photo size cap',
            'type' => 'int',
            'default' => 5,
            'rules' => ['required', 'integer', 'min:1', 'max:50'],
            'help' => 'Largest photo file in megabytes. Placeholder value.',
            'placeholder' => true,
        ],

        'max_video_mb' => [
            'group' => 'media',
            'label' => 'Video size cap',
            'type' => 'int',
            'default' => 50,
            'rules' => ['required', 'integer', 'min:1', 'max:500'],
            'help' => 'Largest video file in megabytes. Placeholder value.',
            'placeholder' => true,
        ],

        'grid_page_size' => [
            'group' => 'discovery',
            'label' => 'Grid page size',
            'type' => 'int',
            'default' => 18,
            'rules' => ['required', 'integer', 'min:3', 'max:60'],
            'help' => 'Profiles loaded per batch in the two-column discovery grid.',
        ],

        'post_body_max' => [
            'group' => 'social',
            'label' => 'Post length',
            'type' => 'int',
            'default' => 1000,
            'rules' => ['required', 'integer', 'min:1', 'max:5000'],
            'help' => 'Maximum characters in a post or quote-repost.',
        ],

        'comment_body_max' => [
            'group' => 'social',
            'label' => 'Comment length',
            'type' => 'int',
            'default' => 500,
            'rules' => ['required', 'integer', 'min:1', 'max:5000'],
            'help' => 'Maximum characters in a comment or reply.',
        ],

        'post_max_images' => [
            'group' => 'social',
            'label' => 'Images per post',
            'type' => 'int',
            'default' => 4,
            'rules' => ['required', 'integer', 'min:0', 'max:10'],
            'help' => 'Largest number of photos attached to one post.',
        ],

        'post_max_videos' => [
            'group' => 'social',
            'label' => 'Videos per post',
            'type' => 'int',
            'default' => 1,
            'rules' => ['required', 'integer', 'min:0', 'max:4'],
            'help' => 'Largest number of videos attached to one post.',
        ],

        'feed_page_size' => [
            'group' => 'social',
            'label' => 'Feed page size',
            'type' => 'int',
            'default' => 10,
            'rules' => ['required', 'integer', 'min:3', 'max:50'],
            'help' => 'Posts loaded per batch in the feed and profile post lists.',
        ],

        'campus_verification_enabled' => [
            'group' => 'campus',
            'label' => 'Campus verification',
            'type' => 'bool',
            'default' => false,
            'rules' => ['boolean'],
            'help' => 'When on, unverified members see the campus email sheet after login. Turning it off hides every campus-verification UI and requirement.',
        ],

        'crush_per_hour' => [
            'group' => 'crushes',
            'label' => 'Crushes per hour',
            'type' => 'int',
            'default' => 30,
            'rules' => ['required', 'integer', 'min:1', 'max:1000'],
            'help' => 'Crushes one member can send per hour. Placeholder value.',
            'placeholder' => true,
        ],

        'crush_cooldown_days' => [
            'group' => 'crushes',
            'label' => 'Decline cooldown',
            'type' => 'int',
            'default' => 30,
            'rules' => ['required', 'integer', 'min:0', 'max:365'],
            'help' => 'Days before a sender can send another Crush to the same person after a decline. Zero allows an immediate retry.',
            'placeholder' => true,
        ],

        'messages_per_minute' => [
            'group' => 'security',
            'label' => 'Message limit per minute',
            'type' => 'int',
            'default' => 30,
            'rules' => ['required', 'integer', 'min:1', 'max:1000'],
            'help' => 'Paid chat messages one member can send per minute. Assumed default.',
            'placeholder' => true,
        ],

    ],

];
