<?php

namespace App\Services\FreeAgent;

class ResourceCatalog
{
    /**
     * @var array<string, array{path: string, description: string, filters: array<int, string>, requires: array<int, string>, single: bool, web: ?string}>
     */
    public const RESOURCES = [
        'transactions' => [
            'path' => 'accounting/transactions',
            'description' => 'Double-entry ledger lines; filter by nominal_code and dates',
            'filters' => ['from_date', 'to_date', 'nominal_code'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'journal_sets' => [
            'path' => 'journal_sets',
            'description' => 'Manual journal entries',
            'filters' => ['from_date', 'to_date', 'updated_since', 'tag'],
            'requires' => [],
            'single' => true,
            'web' => 'journal_sets',
        ],
        'bank_accounts' => [
            'path' => 'bank_accounts',
            'description' => 'Bank, credit card and PayPal accounts with balances',
            'filters' => ['view'],
            'requires' => [],
            'single' => true,
            'web' => 'bank_accounts',
        ],
        'bank_transactions' => [
            'path' => 'bank_transactions',
            'description' => 'Statement lines for one bank account (bank_account filter required); view: all|unexplained|explained|manual|imported|marked_for_review',
            'filters' => ['bank_account', 'from_date', 'to_date', 'updated_since', 'view'],
            'requires' => ['bank_account'],
            'single' => true,
            'web' => null,
        ],
        'bank_transaction_explanations' => [
            'path' => 'bank_transaction_explanations',
            'description' => 'How statement lines were explained to categories (bank_account filter required)',
            'filters' => ['bank_account', 'from_date', 'to_date', 'updated_since'],
            'requires' => ['bank_account'],
            'single' => true,
            'web' => null,
        ],
        'invoices' => [
            'path' => 'invoices',
            'description' => 'Sales invoices; view: all|open|overdue|open_or_overdue|draft|paid|last_N_months (no date range — use view)',
            'filters' => ['view', 'contact', 'project', 'updated_since', 'sort', 'nested_invoice_items'],
            'requires' => [],
            'single' => true,
            'web' => 'invoices',
        ],
        'bills' => [
            'path' => 'bills',
            'description' => 'Purchase bills; view: all|open|overdue|open_or_overdue|paid|recurring',
            'filters' => ['view', 'from_date', 'to_date', 'updated_since', 'contact', 'project'],
            'requires' => [],
            'single' => true,
            'web' => 'bills',
        ],
        'credit_notes' => [
            'path' => 'credit_notes',
            'description' => 'Credit notes issued against invoices',
            'filters' => ['view', 'contact', 'project', 'updated_since', 'sort'],
            'requires' => [],
            'single' => true,
            'web' => 'credit_notes',
        ],
        'credit_note_reconciliations' => [
            'path' => 'credit_note_reconciliations',
            'description' => 'Allocations of credit notes to invoices',
            'filters' => ['updated_since'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'estimates' => [
            'path' => 'estimates',
            'description' => 'Estimates and quotes',
            'filters' => ['view', 'contact', 'project', 'updated_since'],
            'requires' => [],
            'single' => true,
            'web' => 'estimates',
        ],
        'expenses' => [
            'path' => 'expenses',
            'description' => 'Out-of-pocket expenses claimed by users',
            'filters' => ['view', 'from_date', 'to_date', 'updated_since', 'project', 'user'],
            'requires' => [],
            'single' => true,
            'web' => 'expenses',
        ],
        'recurring_invoices' => [
            'path' => 'recurring_invoices',
            'description' => 'Recurring invoice templates',
            'filters' => ['view', 'contact'],
            'requires' => [],
            'single' => true,
            'web' => 'recurring_invoices',
        ],
        'categories' => [
            'path' => 'categories',
            'description' => 'Chart of accounts (prefer the list_categories tool)',
            'filters' => ['sub_accounts'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'company' => [
            'path' => 'company',
            'description' => 'The company record (single object)',
            'filters' => [],
            'requires' => [],
            'single' => false,
            'web' => null,
        ],
        'contacts' => [
            'path' => 'contacts',
            'description' => 'Clients and suppliers; view: all|active|clients|suppliers|open_clients|open_suppliers|hidden',
            'filters' => ['view', 'sort', 'updated_since'],
            'requires' => [],
            'single' => true,
            'web' => 'contacts',
        ],
        'projects' => [
            'path' => 'projects',
            'description' => 'Projects; view: all|active|completed|cancelled|hidden',
            'filters' => ['view', 'contact', 'updated_since', 'sort'],
            'requires' => [],
            'single' => true,
            'web' => 'projects',
        ],
        'users' => [
            'path' => 'users',
            'description' => 'Users and their permission levels',
            'filters' => ['view'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'currencies' => [
            'path' => 'currencies',
            'description' => 'Supported currencies',
            'filters' => [],
            'requires' => [],
            'single' => false,
            'web' => null,
        ],
        'price_list_items' => [
            'path' => 'price_list_items',
            'description' => 'Reusable invoice line items',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'stock_items' => [
            'path' => 'stock_items',
            'description' => 'Stock items and quantities',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'properties' => [
            'path' => 'properties',
            'description' => 'Properties (unincorporated landlords only)',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'vat_returns' => [
            'path' => 'vat_returns',
            'description' => 'VAT returns (read only — this server can never file)',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'corporation_tax_returns' => [
            'path' => 'corporation_tax_returns',
            'description' => 'Corporation tax returns (read only)',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'income_tax_returns' => [
            'path' => 'income_tax_returns',
            'description' => 'Income tax returns (read only)',
            'filters' => ['user'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'self_assessment_returns' => [
            'path' => 'self_assessment_returns',
            'description' => 'Self assessment returns (read only)',
            'filters' => ['user'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'sales_tax_periods' => [
            'path' => 'sales_tax_periods',
            'description' => 'Sales tax (VAT) registration periods and rates',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'sales_tax' => [
            'path' => 'ec_moss/sales_tax_rates',
            'description' => 'EC MOSS sales tax rates for a country and date',
            'filters' => ['country', 'date'],
            'requires' => ['country'],
            'single' => false,
            'web' => null,
        ],
        'cis_bands' => [
            'path' => 'cis_bands',
            'description' => 'Construction Industry Scheme deduction bands',
            'filters' => [],
            'requires' => [],
            'single' => false,
            'web' => null,
        ],
        'capital_assets' => [
            'path' => 'capital_assets',
            'description' => 'Capital assets and their written-down values',
            'filters' => ['view'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'capital_asset_types' => [
            'path' => 'capital_asset_types',
            'description' => 'Capital asset types',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'depreciation_profiles' => [
            'path' => 'depreciation_profiles',
            'description' => 'Depreciation profiles for capital asset types',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'hire_purchases' => [
            'path' => 'hire_purchases',
            'description' => 'Hire purchase agreements',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'final_accounts_reports' => [
            'path' => 'final_accounts_reports',
            'description' => 'End-of-year final accounts reports',
            'filters' => [],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'payroll' => [
            'path' => 'payroll',
            'description' => 'Payroll periods for a tax year (year filter required, e.g. 2026); add period 0-11 for payslips',
            'filters' => ['year', 'period'],
            'requires' => ['year'],
            'single' => false,
            'web' => null,
        ],
        'payroll_profiles' => [
            'path' => 'payroll_profiles',
            'description' => 'Payroll profiles for a tax year (year filter required)',
            'filters' => ['year'],
            'requires' => ['year'],
            'single' => false,
            'web' => null,
        ],
        'tasks' => [
            'path' => 'tasks',
            'description' => 'Billable tasks on projects',
            'filters' => ['project', 'view', 'updated_since', 'sort'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
        'timeslips' => [
            'path' => 'timeslips',
            'description' => 'Time tracked against tasks and projects',
            'filters' => ['from_date', 'to_date', 'updated_since', 'user', 'project', 'task', 'view'],
            'requires' => [],
            'single' => true,
            'web' => null,
        ],
    ];

    private const URI_FILTERS = [
        'bank_account' => 'bank_accounts',
        'contact' => 'contacts',
        'project' => 'projects',
        'user' => 'users',
        'task' => 'tasks',
    ];

    public static function names(): array
    {
        return array_keys(self::RESOURCES);
    }

    public static function get(string $resource): ?array
    {
        return self::RESOURCES[$resource] ?? null;
    }

    public static function describeAll(): string
    {
        return collect(self::RESOURCES)
            ->map(fn (array $resource, string $name) => "- {$name}: {$resource['description']}")
            ->implode("\n");
    }

    public static function expandUriFilter(string $filter, string $value): string
    {
        $resource = self::URI_FILTERS[$filter] ?? null;

        if (! $resource || ! ctype_digit($value)) {
            return $value;
        }

        $host = config('freeagent.sandbox') ? 'https://api.sandbox.freeagent.com' : 'https://api.freeagent.com';

        return "{$host}/v2/{$resource}/{$value}";
    }
}
