<?php

namespace Tests;

use App\Services\SupplierMail\Microsoft365;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Every email goes out from its user's own mailbox, through Microsoft 365
        // (App\Services\SupplierMail\SendAsUser). Here Microsoft 365 is set up and
        // what it sends lands in the "array" mailer: Mail::mailer('array')->getSymfonyTransport()->messages().
        config(['mail.microsoft' => [
            'tenant_id' => 'test-tenant',
            'client_id' => 'test-client',
            'client_secret' => 'test-secret',
            'host' => 'smtp.office365.com',
            'port' => 587,
            'domains' => [],
        ]]);
        Mail::extend(Microsoft365::TRANSPORT, fn () => Mail::mailer('array')->getSymfonyTransport());
    }

    /**
     * The body POST /api/orders takes for one style: the shared fields at the
     * top, the style's own fields (and files) as styles[0].
     */
    protected function newOrderPayload(array $fields): array
    {
        $styleKeys = ['style', 'item_name', 'item_received', 'order_qty', 'dev_sample_qty', 'color', 'size', 'composition', 'attachments'];

        return [
            ...array_diff_key($fields, array_flip($styleKeys)),
            'styles' => [array_intersect_key($fields, array_flip($styleKeys))],
        ];
    }

    /** Microsoft 365 cannot be reached: a real SMTP connection to a port nothing listens on. */
    protected function microsoft365Unreachable(): void
    {
        config(['mail.microsoft.host' => '127.0.0.1', 'mail.microsoft.port' => 1]);
        Mail::extend(Microsoft365::TRANSPORT, fn () => new EsmtpTransport('127.0.0.1', 1));
    }

    /** Microsoft 365 sending is not set up: users can only send through a mailbox they connected. */
    protected function withoutMicrosoft365(): void
    {
        config(['mail.microsoft.client_secret' => '']);
    }
}
