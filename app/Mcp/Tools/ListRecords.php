<?php

namespace App\Mcp\Tools;

use App\Services\FreeAgent\FreeAgent;
use App\Services\FreeAgent\RecordPresenter;
use App\Services\FreeAgent\ResourceCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_records')]
#[Description('List any FreeAgent resource not covered by a purpose-built tool: banking, documents, reference data, tax returns (read only), assets, payroll and time tracking. Pass documented filters per resource; unknown filters are rejected with the allowed list.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class ListRecords extends FreeAgentTool
{
    public function __construct(
        private FreeAgent $freeAgent,
        private RecordPresenter $presenter,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'resource' => $schema->string()
                ->enum(ResourceCatalog::names())
                ->description("The resource to list:\n".ResourceCatalog::describeAll())
                ->required(),
            'filters' => $schema->object()
                ->description('Filter params for the chosen resource as key/value pairs, e.g. {"view": "open"} or {"from_date": "2026-01-01"}. Resource filters (contact, project, user, bank_account, task) accept a numeric id.'),
            'page' => $schema->integer()
                ->description('Page number, 50 records per page. Defaults to 1.')
                ->default(1),
        ];
    }

    protected function execute(Request $request): Response
    {
        $name = $request->get('resource', '');
        $resource = ResourceCatalog::get($name);

        if (! $resource) {
            return Response::error("Unknown resource \"{$name}\". Valid resources:\n".ResourceCatalog::describeAll());
        }

        $filters = (array) $request->get('filters', []);

        if ($unknown = array_diff(array_keys($filters), $resource['filters'])) {
            return Response::error(
                'Unknown filter(s) for '.$name.': '.implode(', ', $unknown).'. '
                .(filled($resource['filters']) ? 'Allowed filters: '.implode(', ', $resource['filters']).'.' : 'This resource takes no filters.')
            );
        }

        if ($missing = array_diff($resource['requires'], array_keys(array_filter($filters)))) {
            return Response::error($name.' requires the '.implode(' and ', $missing).' filter(s). '.$resource['description'].'.');
        }

        [$path, $query] = $this->pathAndQuery($name, $resource, $filters);

        if ($name === 'company') {
            $record = $this->freeAgent->get($path, cacheTtl: FreeAgent::REFERENCE_TTL);

            return Response::text($this->presenter->detail($record['company'] ?? $record, null));
        }

        $page = max(1, (int) $request->get('page', 1));
        $result = $this->freeAgent->page($path, $query, $page);

        if (blank($result->records)) {
            return Response::error(
                'No '.$name.' found'.(filled($query) ? ' with those filters' : '').($page > 1 ? ' on page '.$page : '').'. '
                .'Try removing filters or widening the date range.'
            );
        }

        $lines = [
            '# '.str_replace('_', ' ', $name).' (page '.$page.(filled($result->total) ? ', '.$result->total.' total' : '').')',
            '',
            $this->presenter->table($result->records, $resource['web']),
        ];

        if ($result->truncated) {
            $lines[] = '';
            $lines[] = '_More records available — request page '.($page + 1).', or narrow with filters._';
        }

        return Response::text(implode("\n", $lines));
    }

    private function pathAndQuery(string $name, array $resource, array $filters): array
    {
        $path = $resource['path'];

        if (in_array($name, ['payroll', 'payroll_profiles'])) {
            $path .= '/'.$filters['year'];

            if (filled($filters['period'] ?? null)) {
                $path .= '/'.$filters['period'];
            }

            return [$path, []];
        }

        $query = collect($filters)
            ->map(fn ($value, string $filter) => ResourceCatalog::expandUriFilter($filter, (string) $value))
            ->all();

        return [$path, $query];
    }
}
