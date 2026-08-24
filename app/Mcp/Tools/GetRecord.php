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

#[Name('get_record')]
#[Description('Fetch a single FreeAgent record by resource and id — the full detail of an invoice, bill, contact, bank account, tax return and so on. Find ids with list_records or from the ledger tools.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class GetRecord extends FreeAgentTool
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
                ->description("The resource type:\n".ResourceCatalog::describeAll())
                ->required(),
            'id' => $schema->string()
                ->description('The record id, e.g. "42".')
                ->required(),
        ];
    }

    protected function execute(Request $request): Response
    {
        $request->validate([
            'resource' => 'required|string',
            'id' => 'required|string',
        ], [
            'id.required' => 'Provide the record id — find one with list_records first.',
        ]);

        $name = $request->get('resource');
        $resource = ResourceCatalog::get($name);

        if (! $resource) {
            return Response::error("Unknown resource \"{$name}\". Valid resources:\n".ResourceCatalog::describeAll());
        }

        if (! $resource['single']) {
            return Response::error($name.' has no single-record endpoint — use list_records instead.');
        }

        $json = $this->freeAgent->get($resource['path'].'/'.trim($request->get('id')));

        $record = collect($json)->first(fn ($value) => is_array($value)) ?? $json;

        return Response::text($this->presenter->detail($record, $resource['web']));
    }
}
