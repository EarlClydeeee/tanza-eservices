<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Service;
use App\Models\User;
use App\Support\Csv;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Loads bills from a daily file. Any bad row stops the whole file, so a half-loaded day cannot happen. */
class BillImporter
{
    public const COLUMNS = ['account_number', 'period', 'amount', 'due_date'];

    /** @return array{errors: list<string>, added: int, updated: int, skipped: int} */
    public function import(Service $service, string $path, User $user): array
    {
        $result = ['errors' => [], 'added' => 0, 'updated' => 0, 'skipped' => 0];
        $rows = Csv::read($path, self::COLUMNS);
        if ($rows === null) {
            return ['errors' => ['The first row must have these columns: '.implode(', ', self::COLUMNS).'.']] + $result;
        }
        $clean = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $account = strtoupper($row['account_number']);
            $amount = Money::parse($row['amount']);
            $due = Carbon::hasFormat($row['due_date'], 'Y-m-d') ? $row['due_date'] : null;
            $key = "$account|{$row['period']}";
            $error = match (true) {
                $account === '' || strlen($account) > 60 => 'account_number is missing or too long.',
                $row['period'] === '' || strlen($row['period']) > 40 => 'period is missing or too long.',
                ! $amount => 'amount must be more than zero, like 3260.00.',
                ! $due => 'due_date must look like 2027-03-31.',
                isset($clean[$key]) => 'this account and period appear twice.',
                default => null,
            };
            if ($error) {
                $result['errors'][] = "Row $line: $error";

                continue;
            }
            $clean[$key] = ['account_number' => $account, 'period' => $row['period'], 'amount_centavos' => $amount, 'due_on' => $due];
        }
        if ($result['errors']) {
            $result['errors'] = array_slice($result['errors'], 0, 20);

            return $result;
        }

        DB::transaction(function () use ($service, $clean, $user, &$result) {
            foreach (array_chunk(array_values($clean), 500) as $chunk) {
                $existing = Bill::where('service_id', $service->id)->whereIn('account_number', array_column($chunk, 'account_number'))
                    ->lockForUpdate()->get()->keyBy(fn ($b) => "{$b->account_number}|{$b->period}");
                $new = [];
                foreach ($chunk as $row) {
                    $bill = $existing->get("{$row['account_number']}|{$row['period']}");
                    if (! $bill) {
                        $new[] = $row + ['uuid' => (string) Str::uuid(), 'service_id' => $service->id, 'label' => $service->name, 'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()];
                        $result['added']++;
                    } elseif ($bill->status !== 'unpaid') {
                        $result['skipped']++;
                    } else {
                        $bill->update($row);
                        $result['updated']++;
                    }
                }
                Bill::insert($new);
            }
            AuditLog::record('bills.imported', $service->slug, array_diff_key($result, ['errors' => 1]), $user);
        });

        return $result;
    }
}
