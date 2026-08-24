<?php

namespace App\Mcp\Tools;

use App\Services\FreeAgent\Format;
use App\Services\FreeAgent\FreeAgent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_categories')]
#[Description('The full chart of accounts: nominal code, name and type for every category, including bank account and user sub-accounts. Call this before referring to any nominal code — never guess codes.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class ListCategories extends FreeAgentTool
{
    private const GROUPS = [
        'income_categories' => 'Income',
        'cost_of_sales_categories' => 'Cost of Sales',
        'admin_expenses_categories' => 'Admin Expenses',
        'general_categories' => 'General (assets / liabilities / capital)',
    ];

    public function __construct(private FreeAgent $freeAgent) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()
                ->description('Optional case-insensitive filter on category name or nominal code, e.g. "director" or "907".'),
        ];
    }

    protected function execute(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $json = $this->freeAgent->get('categories', ['sub_accounts' => 'true'], FreeAgent::REFERENCE_TTL);

        $rows = [];

        foreach (self::GROUPS as $key => $type) {
            foreach ($json[$key] ?? [] as $category) {
                $code = $category['display_nominal_code'] ?? $category['nominal_code'] ?? '';
                $name = $category['description'] ?? '';

                if ($search && ! Str::contains($code.' '.($category['nominal_code'] ?? '').' '.$name, $search, ignoreCase: true)) {
                    continue;
                }

                $rows[] = [$code, $name, $type];
            }
        }

        if (blank($rows)) {
            return Response::error(
                $search
                    ? "No categories match \"{$search}\". Try a shorter search term, or call list_categories with no search to see the full chart of accounts."
                    : 'FreeAgent returned no categories. Check the connection with `php artisan freeagent:status`.'
            );
        }

        return Response::text(Format::table(['Code', 'Name', 'Type'], $rows));
    }
}
