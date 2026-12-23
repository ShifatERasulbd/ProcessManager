<?php

return [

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

    'default' => env('MAIL_MAILER', 'log'),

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
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
            // Emails this server sends for users without a mailbox of their own
            // are from the user's address, but the envelope sender (MAIL FROM,
            // where bounces go) is the account this server signs in as.
            'return_path' => ['address' => env('MAIL_FROM_ADDRESS'), 'name' => null],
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

        // Writes each email to storage/logs/mail.log (see the "mail" log
        // channel) instead of sending it, so laravel.log keeps only real log entries.
        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL', 'mail'),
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
    | The company address. Every email the app sends is from the signed-in
    | user who sends it, by the address they sign in with, through their own
    | mailbox when they have one (see "Microsoft 365" below, or a mailbox
    | connected on their profile), else through the default mailer above
    | (App\Services\SupplierMail\SendAsUser). Only a user without a valid
    | address sends from this one.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Order Emails to Suppliers
    |--------------------------------------------------------------------------
    |
    | Emails sent from an order's "Email suppliers" page go out from the
    | signed-in user's address, through their own mailbox (see "Microsoft
    | 365" below). Optional addresses here are blind-copied on every email,
    | whatever the user types. Leave this empty to send only to the addresses
    | the user types. Comma-separated.
    |
    */

    'supplier_emails' => [
        'always_bcc' => array_values(array_filter(array_map(
            fn (string $address) => strtolower(trim($address)),
            explode(',', (string) env('MAIL_SUPPLIER_ALWAYS_BCC', '')),
        ))),

        // The mailbox supplier replies are read from (over IMAP), shown in the
        // email page's Inbox. Replies reach it because every supplier email
        // names it as a Reply-To next to the sender. Leave the username empty
        // to reply only to the signed-in user's address.
        'inbox' => [
            'host' => env('MAIL_INBOX_HOST', env('MAIL_HOST')),
            'port' => (int) env('MAIL_INBOX_PORT', 993),
            'encryption' => env('MAIL_INBOX_ENCRYPTION', 'ssl'),
            'validate_cert' => (bool) env('MAIL_INBOX_VALIDATE_CERT', true),
            'username' => env('MAIL_INBOX_USERNAME', ''),
            'password' => env('MAIL_INBOX_PASSWORD', env('MAIL_PASSWORD')),
            'folder' => env('MAIL_INBOX_FOLDER', 'INBOX'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Microsoft 365
    |--------------------------------------------------------------------------
    |
    | Every email the system sends (to suppliers, answers to the Inbox, order
    | and IE Technical notices, welcome emails, the profile's test email) is
    | from the signed-in user who sends it, through the company's Microsoft
    | 365: From is their address and a copy is in their Outlook "Sent Items". Nobody types a password: the system signs in
    | as an app (OAuth 2.0 client credentials) and sends over SMTP
    | (smtp.office365.com, XOAUTH2). An email Microsoft 365 refuses is saved
    | as failed; it is never sent from another address instead.
    |
    | "domains": the email domains whose users send this way, comma-separated
    | (MAIL_MICROSOFT_DOMAINS=arbellafashion.com,newatlantic.biz). Empty means
    | every user. Others can connect their own mailbox on their profile;
    | until they do (or without these settings), their emails go out through
    | the company mail server, still from their own address.
    |
    | One-time setup by a Microsoft 365 administrator:
    |  1. Entra admin center > App registrations > New registration
    |     (single tenant). Copy its Application (client) ID and Directory
    |     (tenant) ID into MAIL_MICROSOFT_CLIENT_ID / MAIL_MICROSOFT_TENANT_ID.
    |  2. Certificates & secrets > New client secret: copy its Value into
    |     MAIL_MICROSOFT_CLIENT_SECRET (and renew it before it expires).
    |  3. API permissions > Add a permission > APIs my organization uses >
    |     "Office 365 Exchange Online" > Application permissions >
    |     SMTP.SendAsApp. Then "Grant admin consent".
    |  4. In Exchange Online PowerShell (Connect-ExchangeOnline), with the
    |     Object ID from Entra > Enterprise applications > this app:
    |       New-ServicePrincipal -AppId <client id> -ObjectId <object id>
    |       then for each user's mailbox:
    |       Add-MailboxPermission -Identity user@domain -User <object id> -AccessRights FullAccess
    |       Set-CASMailbox -Identity user@domain -SmtpClientAuthenticationDisabled $false
    |
    */

    'microsoft' => [
        'tenant_id' => env('MAIL_MICROSOFT_TENANT_ID'),
        'client_id' => env('MAIL_MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MAIL_MICROSOFT_CLIENT_SECRET'),
        'host' => env('MAIL_MICROSOFT_HOST', 'smtp.office365.com'),
        'port' => (int) env('MAIL_MICROSOFT_PORT', 587),
        'domains' => array_values(array_filter(array_map(
            fn (string $domain) => strtolower(trim($domain)),
            explode(',', (string) env('MAIL_MICROSOFT_DOMAINS', '')),
        ))),
    ],

];
