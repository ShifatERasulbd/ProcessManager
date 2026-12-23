<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\EmailTemplates\EmailTemplatePreview;
use App\Services\EmailTemplates\EmailTemplates;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Super Admin's Email Templates page: the wording of every email the
 * app sends (see EmailTemplates), changed and previewed here.
 */
class EmailTemplateController extends Controller
{
    public function __construct(private readonly EmailTemplates $templates) {}

    /** Every template, in the order the page lists them (see present()). */
    public function index(): JsonResponse
    {
        $settings = Setting::query()
            ->with('editor:id,name')
            ->where('key', 'like', EmailTemplates::SETTING_PREFIX.'%')
            ->get()
            ->keyBy('key');

        return response()->json([
            'templates' => array_map(
                fn (string $key) => $this->present($key, $settings->get(EmailTemplates::SETTING_PREFIX.$key)),
                array_keys($this->templates->templates()),
            ),
        ]);
    }

    /**
     * Saves a template's text: one value for each of its fields. The
     * standard text (every field as it was) puts it back to the standard
     * text. Responds with { template }.
     */
    public function update(Request $request, string $key): JsonResponse
    {
        abort_unless($this->templates->exists($key), 404);

        $validated = $request->validate(...$this->rules($key));
        $this->templates->save($key, $validated, $request->user());

        return response()->json(['template' => $this->present($key, $this->templates->setting($key))]);
    }

    /** The email drawn with the text being written, not saved: { subject, html }. */
    public function preview(Request $request, string $key, EmailTemplatePreview $preview): JsonResponse
    {
        abort_unless($this->templates->exists($key), 404);

        $text = $request->validate(collect($this->templates->fields($key))
            ->mapWithKeys(fn (array $field) => [$field['key'] => ['nullable', 'string', 'max:'.($field['max'] * 2)]])
            ->all());

        return response()->json($preview->render($key, $text, $request->user()));
    }

    /**
     * A template for the page: { key, name, group, to, when, from, fields,
     * placeholders: [{ name, description }], includes, text (now),
     * defaults, customized, updated_at, updated_by }.
     */
    private function present(string $key, ?Setting $setting): array
    {
        $template = $this->templates->template($key);

        return [
            'key' => $key,
            'name' => $template['name'],
            'group' => $template['group'],
            'to' => $template['to'],
            'when' => $template['when'],
            'from' => $template['from'],
            'fields' => $this->templates->fields($key),
            'placeholders' => collect($this->templates->placeholders($key))
                ->map(fn (string $description, string $name) => ['name' => $name, 'description' => $description])
                ->values(),
            'includes' => $template['includes'],
            'text' => $this->templates->current($key, $setting),
            'defaults' => $this->templates->defaults($key),
            'customized' => $setting !== null,
            'updated_at' => $setting?->updated_at,
            'updated_by' => $setting?->editor?->only(['id', 'name']),
        ];
    }

    /** The rules and messages for saving a template's fields: [rules, messages, attributes]. */
    private function rules(string $key): array
    {
        $rules = [];
        $messages = [];
        $attributes = [];

        foreach ($this->templates->fields($key) as $field) {
            $name = $field['key'];
            $attributes[$name] = mb_strtolower($field['label']);

            $rules[$name] = [
                $field['required'] ? 'required' : 'nullable',
                'string',
                'max:'.$field['max'],
                ...($field['multiline'] ? [] : ['not_regex:/[\r\n]/']),
                $this->knownPlaceholders($key),
            ];

            $messages["{$name}.required"] = 'Enter the :attribute.';
            $messages["{$name}.max"] = 'Keep the :attribute to :max characters.';
            $messages["{$name}.not_regex"] = 'The :attribute is one line.';
        }

        return [$rules, $messages, $attributes];
    }

    /** Fails when the text uses a {placeholder} the template does not have. */
    private function knownPlaceholders(string $key): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($key) {
            $unknown = is_string($value) ? $this->templates->unknownPlaceholders($key, $value) : [];

            if ($unknown !== []) {
                $named = implode(', ', array_map(fn (string $name) => '{'.$name.'}', $unknown));
                $fail(count($unknown) === 1
                    ? "{$named} is not a placeholder of this email. Use one from the list."
                    : "{$named} are not placeholders of this email. Use ones from the list.");
            }
        };
    }
}
