<?php

namespace App\Services\EmailTemplates;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The wording of every email the app sends, which the Super Admin changes on
 * the Email Templates page: each email's subject, heading, message, button
 * and closing note, with {placeholders} filled in when it is sent. What an
 * email lists (the order's details, the IE report, the sourcing still
 * missing...) stays as it is.
 *
 * The standard text is below (TEMPLATES). A changed template is saved as a
 * Setting (SETTING_PREFIX.key); saving the standard text again removes it,
 * so the email follows the standard text from then on.
 */
class EmailTemplates
{
    public const SETTING_PREFIX = 'email_templates.';

    public const IE_AUTHORIZED = 'ie_technical_authorized';

    public const CAD_ENTRY_ADDED = 'cad_entry_added';

    public const SAMPLE_SUBMITTED = 'sample_submitted';

    public const ORDER_APPROVAL = 'order_approval';

    public const ORDER_APPROVED = 'order_approved';

    public const SOURCING_REMINDER = 'sourcing_reminder';

    public const SUPPLIER_INQUIRY = 'supplier_inquiry';

    public const SUPPLIER_FOOTER = 'supplier_footer';

    public const USER_CREATED = 'user_created';

    public const PASSWORD_RESET = 'password_reset';

    public const MAILBOX_CONNECTED = 'mailbox_connected';

    /** The parts of an email that can be written, in the order the form shows them. */
    public const FIELDS = ['subject', 'heading', 'body', 'button', 'footer'];

    /** Each part's name on the form, what it is, whether it is needed and how long it may be. */
    private const FIELD_DEFAULTS = [
        'subject' => ['label' => 'Subject', 'hint' => 'The subject line people see in their inbox.', 'required' => true, 'max' => 255, 'multiline' => false],
        'heading' => ['label' => 'Heading', 'hint' => 'The large title at the top of the email.', 'required' => true, 'max' => 150, 'multiline' => false],
        'body' => ['label' => 'Message', 'hint' => 'The text under the heading. Leave an empty line between paragraphs.', 'required' => true, 'max' => 5000, 'multiline' => true],
        'button' => ['label' => 'Button text', 'hint' => 'The words on the button that opens the page.', 'required' => true, 'max' => 60, 'multiline' => false],
        'footer' => ['label' => 'Closing note', 'hint' => 'The small grey text at the end. Optional.', 'required' => false, 'max' => 2000, 'multiline' => true],
    ];

    /** The placeholders of every email about an order. */
    private const ORDER_PLACEHOLDERS = [
        'order_id' => 'The order number, such as 1024',
        'style' => 'The style',
        'item' => 'The item name',
        'quantity' => 'The order quantity, such as 2,400',
        'customer' => 'The customer',
        'buying_office' => 'The buying office',
        'inquiry_date' => 'The inquiry date, such as Dec 22, 2026',
        'merchandiser' => 'The merchandiser who created the order',
    ];

    /** Every email has it. */
    private const COMMON_PLACEHOLDERS = [
        'app_name' => 'The name of this system',
    ];

    private const GROUP_ORDERS = 'Order process';

    private const GROUP_SUPPLIERS = 'Suppliers';

    private const GROUP_ACCOUNTS = 'Accounts';

    /** While a preview is drawn: the text being tried, by template, used in place of the saved text. */
    private array $previewing = [];

    /**
     * Every template, in the order the page lists them: key => { name,
     * group, to, when, from, fields, labels (a field's other name), hints,
     * placeholders (name => what it is), includes (what the email shows
     * besides the text), defaults (the standard text) }.
     */
    public function templates(): array
    {
        return [
            self::IE_AUTHORIZED => [
                'name' => 'IE Technical report authorized',
                'group' => self::GROUP_ORDERS,
                'to' => 'The merchandiser who created the order',
                'when' => 'IE & Technical authorize an order’s IE Technical report (SMV & CM).',
                'from' => 'The person who authorized it',
                'fields' => self::FIELDS,
                'placeholders' => [
                    ...self::ORDER_PLACEHOLDERS,
                    'authorized_by' => 'Who authorized the report',
                    'smv' => 'The SMV received, such as 18.50',
                    'cm' => 'The CM received, such as $1.45',
                ],
                'includes' => [
                    'The order: number, style, item, customer and buying office',
                    'The report: SMV, CM, request and receive dates, delay or advance, who authorized it and their signature',
                    'A button to the order',
                ],
                'defaults' => [
                    'subject' => 'IE Technical report authorized: style {style} (order #{order_id})',
                    'heading' => 'IE Technical report authorized',
                    'body' => "Hello {merchandiser},\n\n{authorized_by} has authorized the IE Technical report (SMV & CM) for the order you created.",
                    'button' => 'View the order',
                    'footer' => 'Sign in to see the order details.',
                ],
            ],
            self::CAD_ENTRY_ADDED => [
                'name' => 'Fabric consumption from CAD',
                'group' => self::GROUP_ORDERS,
                'to' => 'The merchandiser who created the order, and the IE who authorized it (once IE has)',
                'when' => 'CAD gives an order’s fabric consumption.',
                'from' => 'The CAD user who entered it',
                'fields' => self::FIELDS,
                'placeholders' => [
                    ...self::ORDER_PLACEHOLDERS,
                    'recipient_name' => 'The name of the person it is sent to',
                    'entered_by' => 'The CAD user who entered it',
                    'which_order' => '“the order you created”, “the order you authorized at IE” or “the order you created and authorized at IE”, for the person it is sent to',
                    'fabric_consumption' => 'The fabric consumption, such as 1.85 yds per piece',
                ],
                'includes' => [
                    'The order: number, style, item, customer and buying office',
                    'The fabric consumption, who entered it and when',
                    'A button to the order',
                ],
                'defaults' => [
                    'subject' => 'Fabric consumption from CAD: style {style} (order #{order_id})',
                    'heading' => 'Fabric consumption from CAD',
                    'body' => "Hello {recipient_name},\n\n{entered_by} from CAD has given the fabric consumption for {which_order}.",
                    'button' => 'View the order',
                    'footer' => 'Sign in to see the order details.',
                ],
            ],
            self::SAMPLE_SUBMITTED => [
                'name' => 'Sample submitted',
                'group' => self::GROUP_ORDERS,
                'to' => 'The merchandiser who created the order',
                'when' => 'The sample department submits an order’s dev sample.',
                'from' => 'The sample user who submitted it',
                'fields' => self::FIELDS,
                'placeholders' => [
                    ...self::ORDER_PLACEHOLDERS,
                    'recipient_name' => 'The name of the person it is sent to',
                    'submitted_by' => 'Who submitted the sample',
                    'sample_qty' => 'The dev sample requirement, such as 15 pcs',
                ],
                'includes' => [
                    'The order: number, style, item, customer and buying office',
                    'The sample: pieces, when it was requested and submitted, the delay or advance, who submitted it',
                    'A button to the order',
                ],
                'defaults' => [
                    'subject' => 'Sample submitted: style {style} (order #{order_id})',
                    'heading' => 'Sample submitted',
                    'body' => "Hello {recipient_name},\n\n{submitted_by} from the sample department has submitted the dev sample for the order you created.",
                    'button' => 'View the order',
                    'footer' => 'Sign in to see the order details. From now on only you or a super admin can change this sample, from the order\'s page.',
                ],
            ],
            self::ORDER_APPROVAL => [
                'name' => 'Approval request',
                'group' => self::GROUP_ORDERS,
                'to' => 'Every address on the Approval Email page',
                'when' => 'The end of an order’s process: the merchandiser completes its sourcing (fabric mill, down and zipper suppliers, their prices and the FOB price) with IE & Technical, CAD and sample done. If the sourcing was complete first, it is sent when the last of them finishes.',
                'from' => 'The person who finished the last part',
                'fields' => self::FIELDS,
                'placeholders' => [
                    ...self::ORDER_PLACEHOLDERS,
                    'submitted_by' => 'Who finished the last part: usually the merchandiser completing the sourcing (or IE, CAD or the sample department, if they finished after it)',
                ],
                'includes' => [
                    'Its key figures: quantity, SMV, CM and the submitted FOB price',
                    'The order: number, style, item, quantity, composition, customer, buying office, merchandiser, inquiry date, items received and when it was created',
                    'Costing: the FOB price, the freight, duty and other costs with their total, and the buyer deadline with the days left',
                    'Sourcing: fabric mill, down and zipper suppliers with their prices',
                    'IE & Technical: SMV, CM, requested and received dates, deadline, delay or advance, who authorized it and when',
                    'CAD: fabric consumption, requested and completed dates, deadline, delay or advance, who entered it, who authorized it and when',
                    'Sample: dev sample quantity, requested and submitted dates, deadline, delay or advance, who submitted it',
                    'The names of the files the buyer sent',
                    'A button to the order, where it is approved',
                ],
                'defaults' => [
                    'subject' => 'Order #{order_id} is ready for approval',
                    'heading' => 'An order is ready for your approval',
                    'body' => "Hello,\n\nThe sourcing of this order is complete and IE & Technical, CAD and the sample department have all finished their part; {submitted_by} finished the last one. Everything about the order is below. It is ready for your approval.",
                    'button' => 'Review and approve',
                    'footer' => 'Sign in to review the order, then approve it from its page.',
                ],
            ],
            self::ORDER_APPROVED => [
                'name' => 'Order approved',
                'group' => self::GROUP_ORDERS,
                'to' => 'The merchandiser who created the order',
                'when' => 'A superior approves the order.',
                'from' => 'The superior who approved it',
                'fields' => self::FIELDS,
                'placeholders' => [
                    ...self::ORDER_PLACEHOLDERS,
                    'approved_by' => 'Who approved the order',
                ],
                'includes' => [
                    'The order: number, style, item, quantity, buying office, customer and inquiry date',
                    'A button to the approved orders',
                ],
                'defaults' => [
                    'subject' => 'Your order #{order_id} has been approved',
                    'heading' => 'Your order has been approved',
                    'body' => "Hello {merchandiser},\n\n{approved_by} has approved the order you created.",
                    'button' => 'View approved orders',
                    'footer' => 'Sign in to see the order details.',
                ],
            ],
            self::SOURCING_REMINDER => [
                'name' => 'Sourcing reminder',
                'group' => self::GROUP_ORDERS,
                'to' => 'Each merchandiser with orders whose sourcing is not complete',
                'when' => 'At the times set on the Sourcing Reminders page, or with its “Send now”.',
                'from' => 'The Super Admin who saved the schedule, or who pressed “Send now”',
                'fields' => self::FIELDS,
                'labels' => ['button' => 'Link on each order'],
                'hints' => ['button' => 'The words of the link under each order to its Sourcing page.'],
                'placeholders' => [
                    'recipient_name' => 'The merchandiser’s name',
                    'orders' => 'How many orders, such as “1 order” or “3 orders”',
                    'order_count' => 'How many orders, as a number',
                    'orders_label' => '“style 160” for one order, “3 orders” for several',
                    'orders_url' => 'The link to all orders',
                ],
                'includes' => [
                    'Each order still missing sourcing: style, item, number, customer, buying office, how many of the 7 values are filled and which are missing, with the link',
                ],
                'defaults' => [
                    'subject' => 'Reminder: fill in the sourcing of {orders_label}',
                    'heading' => 'Sourcing to fill in',
                    'body' => "Hello {recipient_name},\n\nYou have {orders} whose sourcing is not complete: the fabric mill, down and zipper suppliers, their prices and the submitted FOB price. Please fill in what is missing.",
                    'button' => 'Fill in sourcing',
                    'footer' => 'You get this reminder until every order\'s sourcing is complete. All your orders: {orders_url}',
                ],
            ],
            self::SUPPLIER_INQUIRY => [
                'name' => 'New email to suppliers',
                'group' => self::GROUP_SUPPLIERS,
                'to' => 'Suppliers, from an order’s Email Suppliers page',
                'when' => 'A merchandiser starts a new email to suppliers. This is the text it starts with: they can change it before sending.',
                'from' => 'The merchandiser who sends it',
                'fields' => ['subject', 'body'],
                'labels' => ['subject' => 'Starting subject', 'body' => 'Starting message'],
                'hints' => [
                    'subject' => 'Cut to 255 characters when it is longer.',
                    'body' => 'Keep {style_details}: it lists each style the email covers. Leave an empty line between paragraphs.',
                ],
                'placeholders' => [
                    'styles' => 'The styles, such as “Style 160, 161 - Jkt”',
                    'style_details' => 'Each style’s style, item, quantity and composition, on lines of their own',
                    'order_or_styles' => '“order” for one style, “styles” for several',
                    'attachments_note' => 'A line saying the files are attached, when there are any; nothing otherwise',
                    'sender_name' => 'The name of the person sending it',
                ],
                'includes' => [
                    'The order files the sender picks, attached',
                    'The closing line set in “Footer of supplier emails”',
                ],
                'defaults' => [
                    'subject' => 'Fabric inquiry: {styles}',
                    'body' => "Dear Sir/Madam,\n\nPlease send us your best price and lead time for the following {order_or_styles}:\n\n{style_details}\n\n{attachments_note}\n\nBest regards,\n{sender_name}",
                ],
            ],
            self::SUPPLIER_FOOTER => [
                'name' => 'Footer of supplier emails',
                'group' => self::GROUP_SUPPLIERS,
                'to' => 'Suppliers',
                'when' => 'Every email to suppliers and every answer from the Inbox ends with it.',
                'from' => 'The person who sends it',
                'fields' => ['footer'],
                'labels' => ['footer' => 'Footer'],
                'hints' => ['footer' => 'The small grey text under the message. Leave it empty to add nothing.'],
                'placeholders' => [
                    'sender' => 'The sender’s name and email address, such as “Rahim Uddin (rahim@example.com)”',
                    'sender_name' => 'The sender’s name',
                    'sender_email' => 'The sender’s email address',
                ],
                'includes' => [
                    'The subject and message the sender wrote, and the list of attached files',
                ],
                'defaults' => [
                    'footer' => 'Sent by {sender}. Reply to this email to answer them directly.',
                ],
            ],
            self::USER_CREATED => [
                'name' => 'New account',
                'group' => self::GROUP_ACCOUNTS,
                'to' => 'A new user',
                'when' => 'An admin creates their account on the Users page.',
                'from' => 'The admin who created the account',
                'fields' => self::FIELDS,
                'placeholders' => [
                    'user_name' => 'The new user’s name',
                    'user_email' => 'The email address they sign in with',
                    'created_by' => 'The admin who created the account',
                    'login_url' => 'The sign-in page',
                ],
                'includes' => [
                    'Their email address and password, in a box under the message',
                    'A button to the sign-in page',
                ],
                'defaults' => [
                    'subject' => 'Your account is ready',
                    'heading' => 'Your account is ready',
                    'body' => "Hello {user_name},\n\n{created_by} has created an account for you. Sign in with these details:",
                    'button' => 'Sign in',
                    'footer' => 'Please change your password after you sign in, and delete this email once you have.',
                ],
            ],
            self::PASSWORD_RESET => [
                'name' => 'Password reset',
                'group' => self::GROUP_ACCOUNTS,
                'to' => 'A user who asked to reset their password',
                'when' => 'Someone uses “Forgot password” on the sign-in page.',
                'from' => 'The company address',
                'fields' => self::FIELDS,
                'placeholders' => [
                    'user_name' => 'The user’s name',
                    'expire_minutes' => 'How many minutes the link works for',
                ],
                'includes' => [
                    'A button to the page where they choose a new password',
                ],
                'defaults' => [
                    'subject' => 'Reset your password',
                    'heading' => 'Reset your password',
                    'body' => "Hello {user_name},\n\nWe received a request to reset the password of your {app_name} account. Use the button below to choose a new one.",
                    'button' => 'Reset password',
                    'footer' => 'This link works for {expire_minutes} minutes. If you did not ask to reset your password, you can ignore this email: your password stays the same.',
                ],
            ],
            self::MAILBOX_CONNECTED => [
                'name' => 'Mailbox connected (test email)',
                'group' => self::GROUP_ACCOUNTS,
                'to' => 'The user themself',
                'when' => 'A user sends themself a test email after connecting their mailbox on their profile.',
                'from' => 'The user, through their own mailbox',
                'fields' => ['subject', 'heading', 'body'],
                'placeholders' => [
                    'user_name' => 'The user’s name',
                    'address' => 'The address their emails come from',
                ],
                'includes' => [],
                'defaults' => [
                    'subject' => '{app_name}: your mailbox is connected',
                    'heading' => 'Your mailbox is connected',
                    'body' => "Hello {user_name},\n\nThis test email came through your own mailbox. The emails you send to suppliers from {app_name} will come from {address} in the same way.\n\nCheck that it shows your address as the sender and did not land in spam.",
                ],
            ],
        ];
    }

    /** One template; an unknown key throws. */
    public function template(string $key): array
    {
        return $this->templates()[$key] ?? throw new InvalidArgumentException("There is no email template {$key}.");
    }

    public function exists(string $key): bool
    {
        return array_key_exists($key, $this->templates());
    }

    /**
     * The fields the template has, as the form shows them: [{ key, label,
     * hint, required, max, multiline }].
     */
    public function fields(string $key): array
    {
        $template = $this->template($key);

        return array_map(fn (string $field) => [
            'key' => $field,
            ...self::FIELD_DEFAULTS[$field],
            'label' => $template['labels'][$field] ?? self::FIELD_DEFAULTS[$field]['label'],
            'hint' => $template['hints'][$field] ?? self::FIELD_DEFAULTS[$field]['hint'],
        ], $template['fields']);
    }

    /** The placeholders it may use: name => what it is. */
    public function placeholders(string $key): array
    {
        return [...$this->template($key)['placeholders'], ...self::COMMON_PLACEHOLDERS];
    }

    /** The standard text of each of its fields. */
    public function defaults(string $key): array
    {
        return $this->template($key)['defaults'];
    }

    /** The saved setting of a changed template; null while it has the standard text. */
    public function setting(string $key): ?Setting
    {
        return Setting::query()->with('editor:id,name')->where('key', self::SETTING_PREFIX.$key)->first();
    }

    /** Its text now: what the Super Admin saved, the standard text for any field they did not. */
    public function current(string $key, ?Setting $setting = null): array
    {
        $saved = ($setting ?? $this->setting($key))?->value;
        $text = [];

        foreach ($this->template($key)['fields'] as $field) {
            $text[$field] = is_array($saved) && is_string($saved[$field] ?? null) ? $saved[$field] : $this->defaults($key)[$field];
        }

        return $text;
    }

    /**
     * Saves the template's text, from $by. The standard text is not saved
     * (any saved text is removed instead), so the email follows it.
     */
    public function save(string $key, array $text, User $by): void
    {
        $text = $this->normalize($key, $text);

        if ($text === $this->normalize($key, $this->defaults($key))) {
            $this->setting($key)?->delete();

            return;
        }

        Setting::write(self::SETTING_PREFIX.$key, $text, $by);
    }

    /** The {placeholders} in $text that the template does not have. */
    public function unknownPlaceholders(string $key, string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $matches);

        return array_values(array_diff(array_unique($matches[1]), array_keys($this->placeholders($key))));
    }

    /**
     * The template's text with $values (placeholder => value) filled in: the
     * saved text, or $text when given, or the text being previewed. A
     * placeholder without a value stays as it is written. The subject,
     * heading and button are one line each.
     */
    public function render(string $key, array $values, ?array $text = null): EmailText
    {
        $text ??= $this->previewing[$key] ?? $this->current($key);
        $values = ['app_name' => (string) config('app.name'), ...$values];
        $fields = $this->template($key)['fields'];

        $filled = [];
        foreach (self::FIELDS as $field) {
            $written = in_array($field, $fields, true) ? str_replace("\r\n", "\n", (string) ($text[$field] ?? '')) : '';
            // One pass, so a value that looks like a placeholder is not filled in again.
            $written = preg_replace_callback(
                '/\{([a-z_]+)\}/',
                fn (array $match) => array_key_exists($match[1], $values) ? (string) $values[$match[1]] : $match[0],
                $written,
            );

            $filled[$field] = self::FIELD_DEFAULTS[$field]['multiline']
                // An empty value on a line of its own leaves no gap of empty lines.
                ? trim(preg_replace('/\n[ \t]*(?:\n[ \t]*){2,}/', "\n\n", $written))
                : Str::squish($written);
        }

        return new EmailText(...$filled);
    }

    /** Runs $callback with $text in place of the template's saved text: for the page's preview. */
    public function previewing(string $key, array $text, Closure $callback): mixed
    {
        $this->previewing[$key] = $this->normalize($key, $text);

        try {
            return $callback();
        } finally {
            unset($this->previewing[$key]);
        }
    }

    /** The placeholders of every email about an order, from the order (load its customer, buying office and creator). */
    public static function orderValues(Order $order): array
    {
        return [
            'order_id' => $order->id,
            'style' => $order->style,
            'item' => $order->item_name,
            'quantity' => $order->order_qty !== null ? number_format((int) $order->order_qty) : '',
            'customer' => $order->customer?->name ?? '',
            'buying_office' => $order->buyingOffice?->name ?? '',
            'inquiry_date' => $order->inquiry_date?->format('M d, Y') ?? '',
            'merchandiser' => $order->creator?->name ?? '',
        ];
    }

    /** Only the template's fields, as strings with \n line ends, without spaces around them. */
    private function normalize(string $key, array $text): array
    {
        $normalized = [];

        foreach ($this->template($key)['fields'] as $field) {
            $normalized[$field] = trim(str_replace("\r\n", "\n", (string) ($text[$field] ?? '')));
        }

        return $normalized;
    }
}
