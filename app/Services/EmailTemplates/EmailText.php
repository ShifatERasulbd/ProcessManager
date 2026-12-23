<?php

namespace App\Services\EmailTemplates;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * One email's wording, from the Super Admin's template with its
 * placeholders filled in (see EmailTemplates::render()). A field the email
 * has no use for is ''. Plain text: the HTML views show it with html().
 */
final class EmailText
{
    public function __construct(
        public readonly string $subject = '',
        public readonly string $heading = '',
        public readonly string $body = '',
        public readonly string $button = '',
        public readonly string $footer = '',
    ) {}

    /** The paragraphs of the body or footer, split at blank lines. */
    public function paragraphs(string $field): array
    {
        $text = trim((string) ($this->{$field} ?? ''));

        return $text === '' ? [] : preg_split('/\n[ \t]*\n/', $text);
    }

    /**
     * The line mail programs show under the subject: the body's first
     * paragraph that is not the greeting ("Hello Rahim,").
     */
    public function preheader(): string
    {
        $paragraphs = $this->paragraphs('body');
        $main = collect($paragraphs)->first(fn (string $paragraph) => ! self::isGreeting($paragraph)) ?? ($paragraphs[0] ?? '');

        return Str::limit(Str::squish($main), 150);
    }

    /** A paragraph as HTML: escaped, its line breaks kept and its web addresses made links. */
    public static function html(string $paragraph): HtmlString
    {
        $linked = preg_replace_callback('~https?://[^\s<]+~i', function (array $match) {
            // A full stop or bracket after the address ends the sentence, not the address.
            $url = rtrim($match[0], '.,;:!?)');

            return '<a href="'.$url.'" style="color:#2563eb; word-break:break-all;">'.$url.'</a>'.substr($match[0], strlen($url));
        }, e(trim($paragraph)));

        return new HtmlString(nl2br($linked));
    }

    private static function isGreeting(string $paragraph): bool
    {
        $paragraph = trim($paragraph);

        return str_ends_with($paragraph, ',') && mb_strlen($paragraph) <= 60 && ! str_contains($paragraph, "\n");
    }
}
