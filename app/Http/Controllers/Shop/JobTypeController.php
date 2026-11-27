<?php

namespace App\Http\Controllers\Shop;

use App\Enums\PrintOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\SaveJobTypeRequest;
use App\Models\JobType;
use App\Models\PrintOrder;
use App\Services\JobTypes\JobTypeCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class JobTypeController extends Controller
{
    public function __construct(private readonly JobTypeCatalog $catalog) {}

    public function index(): View
    {
        $tenantId = (int) auth()->user()->company_id;
        $types = $this->catalog->typesForTenant($tenantId);

        $orderCounts = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('job_type', $types->pluck('key'))
            ->selectRaw('job_type, count(*) as aggregate')
            ->groupBy('job_type')
            ->pluck('aggregate', 'job_type');

        return view('shop.job-types.index', [
            'types' => $types->map(fn (JobType $type) => tap($type, function (JobType $type) use ($orderCounts): void {
                $type->setAttribute('orders_count', (int) ($orderCounts[$type->key] ?? 0));
            })),
        ]);
    }

    public function create(): View
    {
        return view('shop.job-types.form', $this->formData(null));
    }

    public function store(SaveJobTypeRequest $request): RedirectResponse
    {
        $company = $request->user()->company;
        $this->catalog->ensureDefaults((int) $company->id);

        $attributes = $this->attributes($request);
        $attributes['key'] = $this->uniqueKey((int) $company->id, $attributes['name']);
        $attributes['is_system'] = false;
        $attributes['tenant_id'] = (int) $company->id;

        JobType::query()->create($attributes);

        return redirect()
            ->route('shop.job-types.index')
            ->with('success', 'Job type created.');
    }

    public function edit(JobType $jobType): View
    {
        return view('shop.job-types.form', $this->formData($jobType));
    }

    public function update(SaveJobTypeRequest $request, JobType $jobType): RedirectResponse
    {
        // The key is immutable: orders reference it. Name, flags and fields
        // can all change; existing orders keep their stored values.
        $jobType->update($this->attributes($request));

        return redirect()
            ->route('shop.job-types.index')
            ->with('success', 'Job type updated.');
    }

    public function destroy(JobType $jobType): RedirectResponse
    {
        abort_if($jobType->is_system, 403, 'Built-in job types cannot be deleted. Deactivate it instead.');
        abort_if($jobType->hasOrders(), 422, 'This job type has orders and cannot be deleted. Deactivate it instead.');

        $jobType->delete();

        return redirect()
            ->route('shop.job-types.index')
            ->with('success', 'Job type deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(SaveJobTypeRequest $request): array
    {
        $data = $request->validated();

        $statusLabels = collect($data['status_labels'] ?? [])
            ->map(fn ($value) => is_string($value) ? trim($value) : $value)
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->all();

        $usedKeys = [];
        $fields = collect($data['fields'] ?? [])
            ->filter(fn (array $field) => filled($field['label'] ?? null))
            ->values()
            ->map(function (array $field, int $index) use (&$usedKeys): array {
                $definition = $this->fieldDefinition($field, $index);

                $base = $definition['key'];
                $suffix = 2;
                while (isset($usedKeys[$definition['key']])) {
                    $definition['key'] = $base.'_'.$suffix;
                    $suffix++;
                }
                $usedKeys[$definition['key']] = true;

                return $definition;
            })
            ->values()
            ->all();

        return [
            'name' => trim((string) $data['name']),
            'sort_order' => (int) ($data['sort_order'] ?? 100),
            'is_active' => $request->boolean('is_active'),
            'uses_pickup' => $request->boolean('uses_pickup'),
            'uses_quantity' => $request->boolean('uses_quantity'),
            'delivery_label' => filled($data['delivery_label'] ?? null) ? trim((string) $data['delivery_label']) : null,
            'needs_design_review' => $request->boolean('needs_design_review'),
            'status_labels' => $statusLabels === [] ? null : $statusLabels,
            'fields' => $fields,
        ];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function fieldDefinition(array $field, int $index): array
    {
        $type = (string) $field['type'];
        $key = filled($field['key'] ?? null)
            ? Str::slug((string) $field['key'], '_')
            : Str::slug((string) $field['label'], '_');
        $key = $key !== '' ? $key : 'field_'.($index + 1);

        $options = [];
        if (in_array($type, ['select', 'multi_select'], true)) {
            foreach (preg_split('/\r\n|\r|\n/', (string) ($field['options'] ?? '')) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                if (str_contains($line, '|')) {
                    [$value, $label] = array_map('trim', explode('|', $line, 2));
                } else {
                    $value = Str::slug($line, '_');
                    $label = $line;
                }

                if ($value === '' || $label === '') {
                    continue;
                }

                $options[] = ['value' => $value, 'label' => $label];
            }
        }

        $showIf = null;
        $showIfField = trim((string) ($field['show_if_field'] ?? ''));
        if ($showIfField !== '') {
            $showIf = ['field' => $showIfField];
            $showIfIn = collect(preg_split('/[,,\n]/', (string) ($field['show_if_in'] ?? '')) ?: [])
                ->map(fn ($v) => trim((string) $v))
                ->filter()
                ->values()
                ->all();
            $showIfEquals = trim((string) ($field['show_if_equals'] ?? ''));

            if ($showIfIn !== []) {
                $showIf['in'] = $showIfIn;
            } elseif ($showIfEquals !== '') {
                $showIf['equals'] = $showIfEquals;
            }
        }

        return [
            'key' => $key,
            'label' => trim((string) $field['label']),
            'type' => $type,
            'options' => $options,
            'required' => (bool) ($field['required'] ?? false),
            'help' => filled($field['help'] ?? null) ? trim((string) $field['help']) : null,
            'show_if' => $showIf,
        ];
    }

    private function uniqueKey(int $tenantId, string $name): string
    {
        $base = Str::slug($name, '_');
        $base = $base !== '' ? $base : 'job_type';

        $key = $base;
        $suffix = 2;
        while (
            JobType::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('key', $key)
                ->exists()
        ) {
            $key = $base.'_'.$suffix;
            $suffix++;
        }

        return $key;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?JobType $jobType): array
    {
        return [
            'jobType' => $jobType,
            'fields' => $jobType ? $this->catalog->fields($jobType) : [],
            'library' => JobTypeCatalog::fieldLibrary(),
            'fieldTypes' => JobTypeCatalog::fieldTypes(),
            'statusOptions' => collect(PrintOrderStatus::cases())
                ->mapWithKeys(fn (PrintOrderStatus $status) => [$status->value => $status->label()])
                ->all(),
            'canDelete' => $jobType !== null
                && ! $jobType->is_system
                && ! $jobType->hasOrders(),
        ];
    }
}
