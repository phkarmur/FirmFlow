<?php

namespace Database\Seeders;

use App\Models\ComplianceEvent;
use App\Models\Firm;
use App\Models\PendingIssueLabel;
use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class ServiceCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = json_decode(file_get_contents(database_path('data/starter-service-catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        Firm::query()->each(fn (Firm $firm) => $this->seedFirm($firm, $catalog));
    }

    private function seedFirm(Firm $firm, array $catalog): void
    {
        DB::transaction(function () use ($firm, $catalog): void {
            Firm::whereKey($firm->id)->lockForUpdate()->firstOrFail();
            if (! ComplianceEvent::where('firm_id', $firm->id)->exists()) {
                foreach ($catalog['compliance_events'] as $order => [$code, $title, $day, $months, $scope, $description]) {
                    ComplianceEvent::create([
                        'firm_id' => $firm->id, 'code' => $code, 'title' => $title, 'due_day' => $day,
                        'due_months' => $months, 'scope' => $scope, 'description' => $description, 'sort_order' => $order,
                    ]);
                }
            }

            foreach ($catalog['categories'] as $entry) {
                $category = ServiceCategory::firstOrCreate(['firm_id' => $firm->id, 'name' => $entry['category']]);
                foreach ($entry['services'] as $item) {
                    $service = $category->services()->firstOrCreate(['name' => $item['name']]);
                    foreach ($item['task_types'] as $type) {
                        $milestones = $type['milestones'] ?? [];
                        $checklist = $type['todos'] ?? [];
                        unset($type['milestones'], $type['todos']);

                        $taskType = $service->taskTypes()->firstOrCreate(['name' => $type['name']], $type);
                        foreach ($milestones as $order => [$name, $terminal, $labels]) {
                            $taskType->milestones()->firstOrCreate(['name' => $name], [
                                'sort_order' => $order + 1, 'is_terminal' => $terminal,
                                'auto_resolve_issue_labels' => $labels, 'can_be_completed_by' => ['assigned', 'leader', 'manager'],
                            ]);
                        }
                        foreach ($checklist as $order => [$text, $mandatory]) {
                            $taskType->todoTemplates()->firstOrCreate(['text' => $text], ['sort_order' => $order + 1, 'is_mandatory' => $mandatory]);
                        }
                    }
                }
            }

            foreach ($catalog['issue_labels'] as [$name, $clientSide, $blocks]) {
                PendingIssueLabel::firstOrCreate(
                    ['firm_id' => $firm->id, 'name' => $name],
                    ['is_client_side' => $clientSide, 'blocks_completion' => $blocks],
                );
            }
        });
    }
}
