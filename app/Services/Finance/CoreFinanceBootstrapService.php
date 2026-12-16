<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Company;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;

class CoreFinanceBootstrapService
{
    public const ACC_CASH = '1101';

    public const ACC_BANK = '1102';

    public const ACC_QRIS = '1103';

    public const ACC_RECEIVABLE = '1201';

    public const ACC_INVENTORY = '1301';

    public const ACC_PAYABLE = '2101';

    public const ACC_EQUITY = '3101';

    public const ACC_SALES_REVENUE = '4101';

    public const ACC_SALES_RETURN = '4102';

    public const ACC_SERVICE_LABOR_REVENUE = '4103';

    public const ACC_SERVICE_PARTS_REVENUE = '4104';

    public const ACC_COGS = '5101';

    public const ACC_SERVICE_PARTS_COGS = '5102';

    public const ACC_OPERATING_EXPENSE = '5201';

    /**
     * Ensure baseline Chart of Accounts, payment methods, and financial accounts exist for a company.
     *
     * @return array{accounts: array<string, Account>, payment_methods: array<string, PaymentMethod>, financial_accounts: array<string, FinancialAccount>}
     */
    public function ensureForCompany(Company $company): array
    {
        return DB::transaction(function () use ($company): array {
            $accountDefs = [
                [self::ACC_CASH, 'Kas Toko / Operasional', 'ASSET', 'DEBIT'],
                [self::ACC_BANK, 'Bank Operasional', 'ASSET', 'DEBIT'],
                [self::ACC_QRIS, 'Clearing QRIS / E-Wallet', 'ASSET', 'DEBIT'],
                [self::ACC_RECEIVABLE, 'Piutang Usaha', 'ASSET', 'DEBIT'],
                [self::ACC_INVENTORY, 'Persediaan Barang Dagang', 'ASSET', 'DEBIT'],
                [self::ACC_PAYABLE, 'Hutang Usaha Supplier', 'LIABILITY', 'CREDIT'],
                [self::ACC_EQUITY, 'Modal / Ekuitas Pemilik', 'EQUITY', 'CREDIT'],
                [self::ACC_SALES_REVENUE, 'Pendapatan Penjualan', 'REVENUE', 'CREDIT'],
                [self::ACC_SALES_RETURN, 'Retur & Potongan Penjualan', 'REVENUE', 'DEBIT'],
                [self::ACC_SERVICE_LABOR_REVENUE, 'Pendapatan Jasa Service', 'REVENUE', 'CREDIT'],
                [self::ACC_SERVICE_PARTS_REVENUE, 'Pendapatan Sparepart Service', 'REVENUE', 'CREDIT'],
                [self::ACC_COGS, 'Harga Pokok Penjualan (HPP)', 'EXPENSE', 'DEBIT'],
                [self::ACC_SERVICE_PARTS_COGS, 'HPP Sparepart Service', 'EXPENSE', 'DEBIT'],
                [self::ACC_OPERATING_EXPENSE, 'Beban Operasional Umum', 'EXPENSE', 'DEBIT'],
            ];

            $accounts = [];
            foreach ($accountDefs as [$code, $name, $type, $normal]) {
                $accounts[$code] = Account::query()->firstOrCreate(
                    ['company_id' => $company->id, 'code' => $code],
                    [
                        'name' => $name,
                        'account_type' => $type,
                        'normal_balance' => $normal,
                        'is_active' => true,
                    ]
                );
            }

            $methodDefs = [
                ['CASH', 'Tunai (Cash)', 'CASH'],
                ['TRANSFER', 'Transfer Bank', 'TRANSFER'],
                ['QRIS', 'QRIS / Manual', 'QRIS'],
            ];

            $paymentMethods = [];
            foreach ($methodDefs as [$code, $name, $type]) {
                $paymentMethods[$code] = PaymentMethod::query()->firstOrCreate(
                    ['company_id' => $company->id, 'code' => $code],
                    [
                        'name' => $name,
                        'method_type' => $type,
                        'is_active' => true,
                    ]
                );
            }

            $finAccDefs = [
                ['CASH', 'Kas Operasional', self::ACC_CASH],
                ['BANK', 'Rekening Bank Utama', self::ACC_BANK],
                ['QRIS_CLEARING', 'Akun Clearing QRIS', self::ACC_QRIS],
            ];

            $financialAccounts = [];
            foreach ($finAccDefs as [$kind, $name, $accCode]) {
                $financialAccounts[$kind] = FinancialAccount::query()->firstOrCreate(
                    [
                        'company_id' => $company->id,
                        'branch_id' => null,
                        'account_kind' => $kind,
                    ],
                    [
                        'account_id' => $accounts[$accCode]->id,
                        'name' => $name,
                        'is_active' => true,
                    ]
                );
            }

            ExpenseCategory::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => 'OPEX-GEN'],
                [
                    'name' => 'Biaya Operasional Umum',
                    'account_id' => $accounts[self::ACC_OPERATING_EXPENSE]->id,
                    'is_active' => true,
                ]
            );

            return [
                'accounts' => $accounts,
                'payment_methods' => $paymentMethods,
                'financial_accounts' => $financialAccounts,
            ];
        });
    }

    public function defaultFinancialAccountForMethod(Company $company, PaymentMethod $method): FinancialAccount
    {
        $bootstrapped = $this->ensureForCompany($company);

        $kind = match ($method->method_type) {
            'CASH' => 'CASH',
            'QRIS' => 'QRIS_CLEARING',
            default => 'BANK',
        };

        return $bootstrapped['financial_accounts'][$kind];
    }
}
