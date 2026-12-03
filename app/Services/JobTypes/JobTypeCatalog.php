<?php

namespace App\Services\JobTypes;

use App\Models\JobType;
use App\Models\PrintOrder;
use App\Support\RelataLabels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JobTypeCatalog
{
    /**
     * Request-scoped cache of tenant job types: tenant_id => Collection<JobType>.
     *
     * @var array<int, Collection<int, JobType>>
     */
    private array $cache = [];

    /**
     * Seed the built-in job types for a shop that has none yet.
     */
    public function ensureDefaults(int $tenantId): void
    {
        $exists = JobType::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->exists();

        if ($exists) {
            return;
        }

        $now = now();
        $rows = [];

        foreach (self::defaults() as $key => $definition) {
            $rows[] = [
                'tenant_id' => $tenantId,
                'key' => $key,
                'name' => $definition['name'],
                'sort_order' => $definition['sort_order'],
                'is_active' => true,
                'is_system' => true,
                'uses_pickup' => $definition['uses_pickup'],
                'uses_quantity' => $definition['uses_quantity'],
                'delivery_label' => $definition['delivery_label'],
                'needs_design_review' => $definition['needs_design_review'],
                'status_labels' => $definition['status_labels'] === []
                    ? null
                    : json_encode($definition['status_labels']),
                'fields' => json_encode($definition['fields']),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('job_types')->insert($rows);

        unset($this->cache[$tenantId]);
    }

    /**
     * @return Collection<int, JobType>
     */
    public function typesForTenant(int $tenantId): Collection
    {
        if (! array_key_exists($tenantId, $this->cache)) {
            $this->ensureDefaults($tenantId);

            $this->cache[$tenantId] = JobType::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        }

        return $this->cache[$tenantId];
    }

    /**
     * @return Collection<int, JobType>
     */
    public function activeTypesForTenant(int $tenantId): Collection
    {
        return $this->typesForTenant($tenantId)->where('is_active', true)->values();
    }

    public function findForTenant(int $tenantId, ?string $key): ?JobType
    {
        if ($key === null || $key === '') {
            return null;
        }

        return $this->typesForTenant($tenantId)->firstWhere('key', $key);
    }

    /**
     * Normalized field definitions for a job type.
     *
     * @return list<array<string, mixed>>
     */
    public function fields(JobType $type): array
    {
        $fields = $type->fields ?? [];

        return collect($fields)
            ->filter(fn ($field) => is_array($field) && isset($field['key'], $field['label'], $field['type']))
            ->map(fn (array $field) => [
                'key' => (string) $field['key'],
                'label' => (string) $field['label'],
                'type' => (string) $field['type'],
                'options' => $this->normalizeOptions($field['options'] ?? []),
                'required' => (bool) ($field['required'] ?? false),
                'help' => isset($field['help']) ? (string) $field['help'] : null,
                'show_if' => is_array($field['show_if'] ?? null) ? $field['show_if'] : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Fields visible for the given submitted values (show-if rules applied).
     *
     * @param  array<string, mixed>  $values
     * @return list<array<string, mixed>>
     */
    public function visibleFields(JobType $type, array $values = []): array
    {
        return collect($this->fields($type))
            ->filter(fn (array $field) => $this->isFieldVisible($field, $values))
            ->values()
            ->all();
    }

    public function isFieldVisible(array $field, array $values): bool
    {
        $rule = $field['show_if'] ?? null;
        if (! is_array($rule) || ! isset($rule['field'])) {
            return true;
        }

        $actual = $values[$rule['field']] ?? null;

        if (isset($rule['in']) && is_array($rule['in'])) {
            return in_array($actual, $rule['in'], true);
        }

        if (array_key_exists('equals', $rule)) {
            return $actual === $rule['equals'];
        }

        return true;
    }

    /**
     * Validate submitted specification values against the job type's field
     * definitions and return the cleaned values keyed by field key.
     * Unknown keys are rejected. File-type fields are skipped here; their
     * uploads are handled separately and stored as file names.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function cleanValues(JobType $type, array $values, bool $rejectUnknown = true): array
    {
        $fields = $this->fields($type);
        $allowed = [];
        $byKey = [];

        foreach ($fields as $field) {
            $byKey[$field['key']] = $field;
            $allowed[] = $field['key'];

            if ($this->hasOtherOption($field)) {
                $allowed[] = $field['key'].'_other';
            }
        }

        $unknown = array_diff(array_keys($values), $allowed);
        if ($rejectUnknown && $unknown !== []) {
            throw ValidationException::withMessages([
                'specifications' => 'Unexpected field(s): '.implode(', ', array_map('strval', $unknown)).'.',
            ]);
        }

        $cleaned = [];
        $errors = [];

        foreach ($fields as $field) {
            $key = $field['key'];

            if (! $this->isFieldVisible($field, $values)) {
                continue;
            }

            if ($field['type'] === 'file') {
                continue;
            }

            $raw = $values[$key] ?? null;
            $hasValue = $raw !== null && $raw !== '' && $raw !== [];

            if ($field['required'] && ! $hasValue) {
                $errors["specifications.{$key}"][] = $field['label'].' is required.';

                continue;
            }

            if (! $hasValue) {
                continue;
            }

            $result = $this->cleanScalar($field, $raw);
            if ($result['error'] !== null) {
                $errors["specifications.{$key}"][] = $result['error'];

                continue;
            }

            $cleaned[$key] = $result['value'];

            // Companion "other / custom" free-text field.
            if ($this->needsOtherText($field, $result['value'])) {
                $otherKey = $key.'_other';
                $otherRaw = $values[$otherKey] ?? null;
                if (! is_string($otherRaw) || trim($otherRaw) === '') {
                    $errors["specifications.{$otherKey}"][] = 'Please describe '.$field['label'].' in more detail.';
                } else {
                    $cleaned[$otherKey] = mb_substr(trim($otherRaw), 0, 200);
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if (! $rejectUnknown) {
            // Preserve values for keys no longer in the definition so staff
            // edits never silently drop stored details.
            foreach ($unknown as $key) {
                $raw = $values[$key];
                if (is_scalar($raw) || (is_array($raw) && ! array_filter($raw, fn ($v) => ! is_scalar($v)))) {
                    $cleaned[$key] = $raw;
                }
            }
        }

        return $cleaned;
    }

    /**
     * Short human summary of an order built from the job type's key fields.
     */
    public function summarize(PrintOrder $order, ?JobType $type = null): string
    {
        $type ??= $this->findForTenant((int) $order->tenant_id, (string) $order->job_type);
        $specs = $order->specifications ?? [];

        if ($type !== null) {
            $parts = [];
            foreach ($this->fields($type) as $field) {
                if (count($parts) >= 3) {
                    break;
                }

                $value = $specs[$field['key']] ?? null;
                if ($value === null || $value === '' || $value === []) {
                    continue;
                }

                $parts[] = $this->displayValue($field, $value);
            }

            if ($parts !== []) {
                return implode(' · ', $parts);
            }
        }

        // Fallback for orders whose job type no longer exists.
        $legacy = collect($specs)
            ->filter(fn ($value, $key) => is_scalar($value) && ! str_ends_with((string) $key, '_other') && filled((string) $value))
            ->take(3)
            ->map(fn ($value, $key) => RelataLabels::label((string) $key, (string) $value))
            ->implode(' · ');

        return $legacy !== '' ? $legacy : 'No details recorded';
    }

    public function displayValue(array $field, mixed $value): string
    {
        if (is_array($value)) {
            $value = implode(', ', array_map('strval', $value));
        }

        $value = (string) $value;
        if ($value === '') {
            return '';
        }

        if (in_array($field['type'], ['select', 'multi_select'], true) && $field['options'] !== []) {
            $labels = collect($field['options'])->pluck('label', 'value');
            $known = array_map(
                fn (string $part) => $labels[$part] ?? RelataLabels::label($field['key'], $part),
                explode(',', $value),
            );

            return implode(', ', $known);
        }

        if ($field['type'] === 'yes_no') {
            return $value === 'yes' ? 'Yes' : 'No';
        }

        return RelataLabels::label($field['key'], $value);
    }

    public function statusLabel(?JobType $type, string $status): ?string
    {
        return $type?->statusLabel($status);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function normalizeOptions(mixed $options): array
    {
        if (! is_array($options)) {
            return [];
        }

        $normalized = [];
        foreach ($options as $key => $label) {
            if (is_array($label) && isset($label['value'])) {
                $normalized[] = ['value' => (string) $label['value'], 'label' => (string) ($label['label'] ?? $label['value'])];
            } elseif (is_int($key)) {
                $normalized[] = ['value' => (string) $label, 'label' => (string) $label];
            } else {
                $normalized[] = ['value' => (string) $key, 'label' => (string) $label];
            }
        }

        return $normalized;
    }

    private function hasOtherOption(array $field): bool
    {
        if (! in_array($field['type'], ['select', 'multi_select'], true)) {
            return false;
        }

        return collect($field['options'])->contains(fn (array $option) => in_array($option['value'], ['other', 'custom'], true));
    }

    private function needsOtherText(array $field, mixed $value): bool
    {
        if (! $this->hasOtherOption($field)) {
            return false;
        }

        $values = is_array($value) ? $value : [$value];

        return count(array_intersect($values, ['other', 'custom'])) > 0;
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private function cleanScalar(array $field, mixed $raw): array
    {
        return match ($field['type']) {
            'number' => $this->cleanNumber($raw),
            'select' => $this->cleanSelect($field, $raw),
            'multi_select' => $this->cleanMultiSelect($field, $raw),
            'yes_no' => $this->cleanYesNo($raw),
            'date' => $this->cleanDate($raw),
            'url' => $this->cleanUrl($raw),
            'textarea' => $this->cleanText($raw, 5000),
            default => $this->cleanText($raw, 500),
        };
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private function cleanNumber(mixed $raw): array
    {
        if (! is_numeric($raw)) {
            return ['value' => null, 'error' => 'Enter a number.'];
        }

        return ['value' => $raw + 0, 'error' => null];
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private function cleanSelect(array $field, mixed $raw): array
    {
        $value = is_string($raw) ? trim($raw) : $raw;
        $allowed = collect($field['options'])->pluck('value')->all();

        if (! in_array($value, $allowed, true)) {
            return ['value' => null, 'error' => 'Choose one of the available options.'];
        }

        return ['value' => $value, 'error' => null];
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private function cleanMultiSelect(array $field, mixed $raw): array
    {
        $values = is_array($raw) ? $raw : [$raw];
        $values = array_values(array_filter(array_map(
            fn ($v) => is_string($v) ? trim($v) : $v,
            $values,
        ), fn ($v) => $v !== null && $v !== ''));

        $allowed = collect($field['options'])->pluck('value')->all();
        $invalid = array_diff($values, $allowed);

        if ($invalid !== []) {
            return ['value' => null, 'error' => 'One or more choices are not available.'];
        }

        return ['value' => array_values($values), 'error' => null];
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private function cleanYesNo(mixed $raw): array
    {
        $value = is_string($raw) ? strtolower(trim($raw)) : $raw;

        if (! in_array($value, ['yes', 'no', '1', '0', 1, 0, true, false], true)) {
            return ['value' => null, 'error' => 'Answer yes or no.'];
        }

        return ['value' => in_array($value, ['yes', '1', 1, true], true) ? 'yes' : 'no', 'error' => null];
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private function cleanDate(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return ['value' => null, 'error' => 'Enter a valid date.'];
        }

        try {
            return ['value' => Carbon::parse(trim($raw))->toDateString(), 'error' => null];
        } catch (\Throwable) {
            return ['value' => null, 'error' => 'Enter a valid date.'];
        }
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private function cleanUrl(mixed $raw): array
    {
        $value = is_string($raw) ? trim($raw) : '';

        if ($value === '' || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return ['value' => null, 'error' => 'Enter a valid URL (include https://).'];
        }

        return ['value' => mb_substr($value, 0, 500), 'error' => null];
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private function cleanText(mixed $raw, int $max): array
    {
        if (is_array($raw)) {
            return ['value' => null, 'error' => 'Invalid value.'];
        }

        $value = trim((string) $raw);

        if (mb_strlen($value) > $max) {
            return ['value' => null, 'error' => "Keep this under {$max} characters."];
        }

        return ['value' => $value, 'error' => null];
    }

    /**
     * Field library the owner can pick from when building a job type: every
     * field used by the built-in types plus generic field templates.
     *
     * @return list<array<string, mixed>>
     */
    public static function fieldLibrary(): array
    {
        $library = [];

        foreach (self::defaults() as $definition) {
            foreach ($definition['fields'] as $field) {
                $key = $field['key'];
                if (isset($library[$key])) {
                    continue;
                }

                $library[$key] = [
                    'key' => $key,
                    'label' => $field['label'],
                    'type' => $field['type'],
                    'options' => $field['options'],
                    'required' => false,
                    'help' => $field['help'],
                    'show_if' => null,
                ];
            }
        }

        $generic = [
            'custom_text' => ['Text', 'text'],
            'custom_textarea' => ['Long text', 'textarea'],
            'custom_number' => ['Number', 'number'],
            'custom_select' => ['Dropdown', 'select'],
            'custom_multi' => ['Multiple choice', 'multi_select'],
            'custom_yes_no' => ['Yes / No', 'yes_no'],
            'custom_date' => ['Date', 'date'],
            'custom_url' => ['Web address', 'url'],
            'custom_file' => ['File upload', 'file'],
        ];

        foreach ($generic as $key => [$label, $type]) {
            $library[$key] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'options' => in_array($type, ['select', 'multi_select'], true)
                    ? [['value' => 'option_one', 'label' => 'Option one'], ['value' => 'option_two', 'label' => 'Option two']]
                    : [],
                'required' => false,
                'help' => null,
                'show_if' => null,
            ];
        }

        return array_values($library);
    }

    /**
     * Input types a field definition may use.
     *
     * @return list<string>
     */
    public static function fieldTypes(): array
    {
        return ['text', 'textarea', 'number', 'select', 'multi_select', 'yes_no', 'date', 'url', 'file'];
    }

    /**
     * Built-in job type definitions seeded for every shop.
     *
     * @return array<string, array{name: string, sort_order: int, uses_pickup: bool, uses_quantity: bool, delivery_label: ?string, needs_design_review: bool, status_labels: array<string, string>, fields: list<array<string, mixed>>}>
     */
    public static function defaults(): array
    {
        $marketing = self::marketingFields();

        return [
            'document_printing' => [
                'name' => 'Document printing',
                'sort_order' => 10,
                'uses_pickup' => true,
                'uses_quantity' => false,
                'delivery_label' => null,
                'needs_design_review' => false,
                'status_labels' => [],
                'fields' => self::documentFields(binding: true),
            ],
            'photocopy' => [
                'name' => 'Photocopying',
                'sort_order' => 20,
                'uses_pickup' => true,
                'uses_quantity' => false,
                'delivery_label' => null,
                'needs_design_review' => false,
                'status_labels' => [],
                'fields' => self::documentFields(binding: false),
            ],
            'business_cards' => [
                'name' => 'Business cards',
                'sort_order' => 30,
                'uses_pickup' => true,
                'uses_quantity' => true,
                'delivery_label' => null,
                'needs_design_review' => true,
                'status_labels' => [],
                'fields' => $marketing,
            ],
            'flyers' => [
                'name' => 'Flyers & posters',
                'sort_order' => 40,
                'uses_pickup' => true,
                'uses_quantity' => true,
                'delivery_label' => null,
                'needs_design_review' => true,
                'status_labels' => [],
                'fields' => $marketing,
            ],
            'invitations' => [
                'name' => 'Invitations',
                'sort_order' => 50,
                'uses_pickup' => true,
                'uses_quantity' => true,
                'delivery_label' => null,
                'needs_design_review' => true,
                'status_labels' => [],
                'fields' => $marketing,
            ],
            'banner' => [
                'name' => 'Banner & large format',
                'sort_order' => 60,
                'uses_pickup' => true,
                'uses_quantity' => true,
                'delivery_label' => null,
                'needs_design_review' => true,
                'status_labels' => [],
                'fields' => [
                    self::field('dimensions', 'Dimensions', 'text', ['required' => true, 'help' => 'e.g. 10ft × 4ft or 60cm × 90cm', 'placeholder' => '10ft × 4ft']),
                    self::field('material', 'Material', 'select', [
                        'required' => true,
                        'options' => self::options([
                            'vinyl' => 'Vinyl',
                            'mesh' => 'Mesh vinyl',
                            'coroplast' => 'Coroplast / foam board',
                            'canvas' => 'Canvas',
                            'fabric' => 'Fabric',
                            'paper' => 'Large-format paper',
                            'not_sure' => 'Not sure',
                            'other' => 'Other',
                        ]),
                    ]),
                    self::field('indoor_outdoor', 'Indoor or outdoor?', 'select', [
                        'required' => true,
                        'options' => self::options(['indoor' => 'Indoor', 'outdoor' => 'Outdoor', 'both' => 'Both / not sure']),
                    ]),
                    self::field('finishing', 'Finishing', 'select', [
                        'options' => self::options([
                            'none' => 'None',
                            'eyelets' => 'Eyelets',
                            'hemming' => 'Hemming',
                            'eyelets_and_hemming' => 'Eyelets and hemming',
                            'other' => 'Other',
                        ]),
                        'help' => 'e.g. eyelets, hemming',
                    ]),
                    self::field('artwork', 'Do you have artwork ready?', 'yes_no', ['required' => true]),
                ],
            ],
            'tshirt' => [
                'name' => 'T-shirts & merchandise',
                'sort_order' => 70,
                'uses_pickup' => true,
                'uses_quantity' => false,
                'delivery_label' => null,
                'needs_design_review' => true,
                'status_labels' => [],
                'fields' => [
                    self::field('item', 'Item', 'select', [
                        'required' => true,
                        'options' => self::options([
                            'tshirt' => 'T-shirt',
                            'polo' => 'Polo shirt',
                            'hoodie' => 'Hoodie / sweatshirt',
                            'tank' => 'Tank top / vest',
                            'cap' => 'Cap / hat',
                            'other' => 'Other merchandise',
                        ]),
                    ]),
                    self::field('sizes_breakdown', 'Quantity per size', 'textarea', [
                        'help' => 'e.g. S:2  M:5  L:3  XL:1',
                    ]),
                    self::field('print_position', 'Print position', 'select', [
                        'required' => true,
                        'options' => self::options([
                            'front' => 'Front',
                            'back' => 'Back',
                            'sleeve' => 'Sleeve',
                            'all_over' => 'All over',
                        ]),
                    ]),
                    self::field('colours', 'Colours', 'text', [
                        'help' => 'Shirt colour and print colours, e.g. black shirt, white print',
                    ]),
                    self::field('artwork', 'Do you have artwork ready?', 'yes_no', ['required' => true]),
                ],
            ],
            'design' => [
                'name' => 'Website & digital design',
                'sort_order' => 80,
                'uses_pickup' => false,
                'uses_quantity' => false,
                'delivery_label' => 'Launch date',
                'needs_design_review' => true,
                'status_labels' => [
                    'production' => 'Building',
                    'ready_for_collection' => 'Ready to go live',
                ],
                'fields' => [
                    self::field('business_name', 'Business name', 'text', ['required' => true]),
                    self::field('site_type', 'Type of site', 'select', [
                        'required' => true,
                        'options' => self::options([
                            'business_site' => 'Business website',
                            'portfolio' => 'Portfolio / showcase',
                            'shop' => 'Online shop',
                            'booking' => 'Booking site',
                            'landing' => 'Landing page',
                            'other' => 'Other',
                        ]),
                    ]),
                    self::field('pages_needed', 'Pages needed', 'number', ['help' => 'Approximate number of pages']),
                    self::field('features', 'Features needed', 'multi_select', [
                        'options' => self::options([
                            'booking' => 'Booking',
                            'gallery' => 'Gallery / portfolio',
                            'contact_form' => 'Contact form',
                            'shop' => 'Shop / payments',
                        ]),
                    ]),
                    self::field('brand_colours', 'Logo & brand colours', 'text'),
                    self::field('reference_sites', 'Reference sites', 'textarea', [
                        'help' => 'Paste one site URL per line',
                    ]),
                    self::field('content_ready', 'Is your content ready?', 'yes_no', ['required' => true]),
                    self::field('domain_hosting', 'Domain & hosting', 'text', [
                        'help' => 'e.g. I have a domain, or I need help getting one',
                    ]),
                    self::field('launch_date', 'Launch date', 'date', ['help' => 'When do you want the site live?']),
                ],
            ],
            'other' => [
                'name' => 'Other',
                'sort_order' => 90,
                'uses_pickup' => true,
                'uses_quantity' => true,
                'delivery_label' => null,
                'needs_design_review' => false,
                'status_labels' => [],
                'fields' => [
                    self::field('description', 'What do you need?', 'textarea', ['required' => true]),
                ],
            ],
        ];
    }

    /**
     * Photocopy / document printing field set.
     *
     * @return list<array<string, mixed>>
     */
    private static function documentFields(bool $binding): array
    {
        $fields = [
            self::field('pages', 'How many pages?', 'number', ['required' => true]),
            self::field('copies', 'How many copies?', 'number', ['required' => true]),
            self::field('size', 'Paper size', 'select', [
                'required' => true,
                'options' => self::options(RelataLabels::sizes()),
            ]),
            self::field('color', 'Colour or black & white?', 'select', [
                'required' => true,
                'options' => self::options([
                    'full_colour' => 'Full colour',
                    'black_white' => 'Black & white',
                    'not_sure' => 'Not sure',
                    'other' => 'Other',
                ]),
            ]),
            self::field('sides', 'One or two sides?', 'select', [
                'required' => true,
                'options' => self::options([
                    'single' => 'One side',
                    'double' => 'Both sides',
                    'not_sure' => 'Not sure',
                    'other' => 'Other',
                ]),
            ]),
        ];

        if ($binding) {
            $fields[] = self::field('binding', 'Stapling or binding', 'select', [
                'options' => self::options([
                    'none' => 'None',
                    'staple' => 'Staple',
                    'spiral' => 'Spiral bind',
                    'not_sure' => 'Not sure',
                    'other' => 'Other',
                ]),
            ]);
        }

        return $fields;
    }

    /**
     * Flyers / posters / invitations / business cards field set.
     *
     * @return list<array<string, mixed>>
     */
    private static function marketingFields(): array
    {
        return [
            self::field('size', 'Size', 'select', [
                'required' => true,
                'options' => self::options(RelataLabels::sizes()),
            ]),
            self::field('paper_type', 'Paper / material', 'select', [
                'options' => self::options(RelataLabels::materials()),
            ]),
            self::field('color', 'Colour', 'select', [
                'options' => self::options(RelataLabels::colours()),
            ]),
            self::field('sides', 'Sides', 'select', [
                'options' => self::options(RelataLabels::sides()),
            ]),
            self::field('finishing', 'Finishing', 'select', [
                'options' => self::options(RelataLabels::finishing()),
            ]),
            self::field('wording', 'Wording / text', 'textarea', [
                'help' => 'The exact text that should appear, if you have it',
            ]),
            self::field('has_artwork', 'Do you have a design ready?', 'select', [
                'required' => true,
                'options' => self::options([
                    'ready' => 'Yes, I have my design ready',
                    'draft' => 'I have a draft, please tidy it up',
                    'design' => 'No, please design it for me',
                ]),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private static function field(string $key, string $label, string $type, array $extra = []): array
    {
        return $extra + [
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'options' => [],
            'required' => false,
            'help' => null,
            'show_if' => null,
        ];
    }

    /**
     * @param  array<string, string>|list<string>  $map
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $map): array
    {
        $options = [];
        foreach ($map as $key => $label) {
            if (is_int($key)) {
                $options[] = ['value' => (string) $label, 'label' => (string) $label];
            } else {
                $options[] = ['value' => (string) $key, 'label' => (string) $label];
            }
        }

        return $options;
    }
}
