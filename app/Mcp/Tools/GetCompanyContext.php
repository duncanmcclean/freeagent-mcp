<?php

namespace App\Mcp\Tools;

use App\Services\FreeAgent\Company;
use App\Services\FreeAgent\Format;
use App\Services\FreeAgent\FreeAgent;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_company_context')]
#[Description('Company details: name, type, base currency, fiscal year end, FreeAgent subdomain and users. Cheap orientation call — use it before reasoning about dates or accounting periods.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class GetCompanyContext extends FreeAgentTool
{
    public function __construct(
        private FreeAgent $freeAgent,
        private Company $company,
    ) {}

    protected function execute(Request $request): Response
    {
        $company = $this->company->details();
        $users = $this->freeAgent->get('users', cacheTtl: FreeAgent::REFERENCE_TTL)['users'] ?? [];

        $lines = [
            '# '.($company['name'] ?? 'Company'),
            '',
            '- Type: '.($company['type'] ?? 'unknown'),
            '- Base currency: '.($company['currency'] ?? 'unknown'),
            '- Fiscal year ends: '.($this->company->fiscalYearEnd() ?? 'unknown').' — accounting periods are NOT calendar years',
            '- Company started: '.($company['company_start_date'] ?? 'unknown'),
            '- FreeAgent records start: '.($company['freeagent_start_date'] ?? 'unknown'),
            '- First accounting year ended: '.($company['first_accounting_year_end'] ?? 'unknown'),
            '- Web app: https://'.($company['subdomain'] ?? '?').'.freeagent.com',
        ];

        if (filled($users)) {
            $lines[] = '';
            $lines[] = '## Users';
            $lines[] = '';
            $lines[] = Format::table(['Name', 'Email', 'Role'], array_map(fn (array $user) => [
                trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? '')),
                $user['email'] ?? '',
                $user['role'] ?? '',
            ], $users));
        }

        return Response::text(implode("\n", $lines));
    }
}
