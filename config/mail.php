<?php

$appHost = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost';
$defaultFromAddress = $appHost === 'localhost'
    ? 'noreply@localhost'
    : 'noreply@'.$appHost;

return [

    'newsletter_send_batch_size' => (int) env('NEWSLETTER_SEND_BATCH_SIZE', 10),
    'newsletter_send_batch_delay_us' => (int) env('NEWSLETTER_SEND_BATCH_DELAY_US', 2000000),
    'newsletter_send_delay_us' => (int) env('NEWSLETTER_SEND_DELAY_US', 750000),
    'newsletter_send_daily_limit' => (int) env('NEWSLETTER_SEND_DAILY_LIMIT', 4000),
    'newsletter_auto_start_queue_worker' => (bool) env('NEWSLETTER_AUTO_START_QUEUE_WORKER', true),
    'newsletter_auto_start_queue_name' => (string) env('NEWSLETTER_AUTO_START_QUEUE_NAME', 'default'),
    'newsletter_auto_start_queue_worker_max_time_seconds' => (int) env('NEWSLETTER_AUTO_START_QUEUE_WORKER_MAX_TIME_SECONDS', 900),

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'mailtrap'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', 'sandbox.smtp.mailtrap.io'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'mailtrap' => [
            'transport' => 'smtp',
            'scheme' => env('MAILTRAP_SCHEME', env('MAIL_SCHEME')),
            'url' => env('MAILTRAP_URL', env('MAIL_URL')),
            'host' => env('MAILTRAP_HOST', env('MAIL_HOST', 'sandbox.smtp.mailtrap.io')),
            'port' => env('MAILTRAP_PORT', env('MAIL_PORT', 2525)),
            'username' => env('MAILTRAP_USERNAME', env('MAIL_USERNAME')),
            'password' => env('MAILTRAP_PASSWORD', env('MAIL_PASSWORD')),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', $defaultFromAddress),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Charlie Ross')),
    ],

];
