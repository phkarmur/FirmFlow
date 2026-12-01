<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Firm;
use App\Models\PendingIssueLabel;
use App\Models\Task;
use App\Models\TaskType;
use App\Models\User;
use App\Services\AccountPasswords;
use App\Services\FinancialCalendar;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class TaskWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/tasks/';

    public function test_task_completion_roles_and_audit(): void
    {
        [$firm, $type, $client, $owner] = $this->fixture();
        $staff = $this->user($firm, 'Staff Member', 'staff');
        $label = PendingIssueLabel::create(['firm_id' => $firm->id, 'name' => 'Awaiting approval'])->fresh();
        $type->todoTemplates()->create(['text' => 'Mandatory checklist', 'is_mandatory' => true]);
        $milestone = $type->milestones()->create(['name' => 'Filing complete', 'is_terminal' => true, 'auto_resolve_issue_labels' => [$label->name]]);
        $this->signIn($owner);
        $task = $this->postJson(self::PATH, ['client' => $client->id, 'task_type' => $type->id])
            ->assertCreated()->assertJsonPath('status', 'not_started')->assertJsonPath('due_date_source', 'rule');
        $id = $task->json('id');
        $path = self::PATH.$id.'/';
        $this->patchJson($path, ['title' => 'Revised', 'version' => 0])->assertBadRequest();
        $this->patchJson($path, ['title' => 'Revised', 'version' => 1])->assertOk()->assertJsonPath('version', 2);
        $this->patchJson($path, ['title' => 'Conflict', 'version' => 1])->assertConflict()
            ->assertJsonPath('error', 'Conflict: Someone else has updated this task. Please refresh before saving changes.');

        $this->signIn($staff);
        $this->getJson(self::PATH.'?tile=unassigned')->assertOk()->assertJsonPath('count', 1);
        $this->postJson($path.'add_comment/', ['body' => 'No role yet'])->assertForbidden();
        $this->postJson($path.'pickup/')->assertOk()->assertJsonPath('assigned_user', $staff->id);
        $this->postJson($path.'change_status/', ['status' => 'completed'])->assertBadRequest()->assertJsonCount(2, 'completion_blocked');
        $this->postJson($path.'raise_issue/', ['label_id' => $label->id])->assertCreated()->assertJsonPath('status', 'open');
        $this->postJson($path.'toggle_todo/', ['todo_id' => $task->json('todos.0.id')])->assertOk()->assertJsonPath('status', 'in_process');
        $this->postJson($path.'tick_milestone/', ['milestone_id' => $milestone->id])->assertOk()
            ->assertJsonPath('status', 'completed')->assertJsonPath('issues.0.status', 'resolved');
        $this->postJson($path.'change_status/', ['status' => 'in_process'])->assertForbidden();
        $this->getJson('/api/v1/clients/'.$client->id.'/summary/')->assertOk()->assertJsonPath('by_fy.0.completed', 1);
        $this->assertDatabaseHas('common_auditlog', ['entity_id' => $id, 'action' => 'task.pickup']);
        $this->withoutVite();
        $this->get('/tasks')->assertOk()->assertSee('Revised');
        $this->get('/tasks?view=board')->assertOk()->assertSee('Kanban');
        $this->get('/tasks/'.$id)->assertOk()->assertSee('Filing complete')->assertSee('data-task-panel="history"', false);
        $this->get('/tasks/'.$id.'/print')->assertOk()->assertSee('Print / Save as PDF')->assertSee('Filing complete');
        $this->signIn($owner);
        $this->get('/tasks/new')->assertOk()->assertSee('Create task');
        $this->get('/tasks/new?fragment=1')->assertOk()->assertSee('data-period-form', false)->assertDontSee('<html', false);
    }

    public function test_live_period_uniqueness_mentions_and_private_attachments(): void
    {
        [$firm, $type, $client, $owner] = $this->fixture();
        $staff = $this->user($firm, 'Staff Member', 'staff');
        $this->signIn($owner);
        $fy = app(FinancialCalendar::class)->currentYear($firm);
        $period = $fy->periods()->where('kind', 'month')->firstOrFail();
        $data = ['client' => $client->id, 'task_type' => $type->id, 'period' => $period->id, 'assigned_user' => $owner->id];
        $id = $this->postJson(self::PATH, $data)->assertCreated()->json('id');
        $path = self::PATH.$id.'/';
        $this->postJson(self::PATH, $data)->assertBadRequest()
            ->assertJsonPath('duplicate', "A task for {$client->name} / {$type->name} / {$period->label} already exists.");
        $this->postJson($path.'add_comment/', ['body' => 'Please check this @Staff Member'])->assertCreated()
            ->assertJsonPath('mentions.0', $staff->id);

        Storage::fake('local');
        $this->post($path.'upload_attachment/', ['file' => UploadedFile::fake()->createWithContent('fake.pdf', 'text')])->assertBadRequest();
        $pdf = "%PDF-1.7\nfixture";
        $file = $this->post($path.'upload_attachment/', ['file' => UploadedFile::fake()->createWithContent('document.pdf', $pdf)])
            ->assertCreated()->assertJsonMissingPath('file')->json();
        $this->post($path.'upload_attachment/', ['file' => UploadedFile::fake()->createWithContent('copy.pdf', $pdf)])->assertConflict()
            ->assertJsonPath('duplicate', 'True');
        $this->get($file['download_url'])->assertOk()->assertDownload('document.pdf');
        $this->signIn($staff);
        $this->getJson($path)->assertOk()->assertJsonPath('my_permissions.roles.0', 'member');
        $this->get($file['download_url'])->assertOk();
        $this->deleteJson($path, ['reason' => 'Duplicate'])->assertForbidden();
        $this->signIn($owner);
        $this->deleteJson($path, ['reason' => 'Superseded'])->assertOk();
        $this->postJson(self::PATH, $data)->assertCreated();
        $this->assertSame('deleted', Task::findOrFail($id)->status);
    }

    public function test_task_import_export_approval_and_staff_handover(): void
    {
        [$firm, $type, $client, $owner] = $this->fixture();
        $staff = $this->user($firm, 'Staff Member', 'staff');
        $this->signIn($owner);
        $rows = "Client Name,Task Type Code,Assignee Email,Due Date\nClient,GSTR9,staff@example.test,15/12/2026\n";
        $file = UploadedFile::fake()->createWithContent('tasks.csv', $rows);
        $this->post(self::PATH.'import_spreadsheet/', ['file' => $file])->assertOk()->assertJsonPath('imported_count', 1);
        $task = Task::firstOrFail();
        $this->assertSame('2026-12-15', $task->due_date->toDateString());
        $this->get(self::PATH.'export/')->assertOk()->assertDownload('tasks.csv');
        $this->get(self::PATH.'export/?format_type=xlsx')->assertOk()->assertDownload('tasks.xlsx');
        $this->postJson(self::PATH.'bulk_action/', ['ids' => [$task->id], 'action' => 'priority', 'value' => 'high'])
            ->assertOk()->assertJsonPath('done', 1);

        $staffPath = '/api/v1/accounts/users/'.$staff->id.'/';
        $this->patchJson($staffPath, ['is_active' => false])->assertBadRequest();
        $this->postJson($staffPath.'move_tasks/', ['preview' => true])->assertOk()->assertJsonPath('counts.assigned', 1);
        $this->postJson($staffPath.'move_tasks/', ['to_user_id' => $owner->id, 'reason' => 'Staff handover'])
            ->assertOk()->assertJsonPath('moved.assigned', 1);
        $this->patchJson($staffPath, ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
        $this->patchJson('/api/v1/clients/'.$client->id.'/', ['is_active' => false])->assertConflict()->assertJsonPath('requires_confirmation', true);
        $this->deleteJson('/api/v1/clients/'.$client->id.'/')->assertBadRequest();
        $this->patchJson('/api/v1/clients/'.$client->id.'/', ['is_active' => false, 'confirm_deactivate' => true])
            ->assertOk()->assertJsonPath('is_active', false);
        $this->postJson(self::PATH.$task->id.'/log_time/', ['work_date' => now()->toDateString(), 'minutes' => 60])->assertCreated();
        $this->getJson(self::PATH.'time-logs/')->assertOk()->assertJsonPath('count', 1);
        $this->postJson(self::PATH.'personal-todos/', ['text' => 'Check status'])->assertCreated();
        $this->postJson(self::PATH.'sticky-notes/', ['title' => 'Reminder'])->assertCreated();
    }

    private function fixture(): array
    {
        $firm = Firm::create(['name' => 'Example Practice'])->fresh();
        $firm->branches()->create(['name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);
        app(FinancialCalendar::class)->ensure($firm);
        $this->seed(ServiceCatalogSeeder::class);
        $type = TaskType::where('code', 'GSTR9')->firstOrFail();
        $client = Client::create(['firm_id' => $firm->id, 'name' => 'Client'])->fresh();

        return [$firm, $type, $client, $this->user($firm, 'Firm Owner', 'superadmin')];
    }

    private function user(Firm $firm, string $name, string $role): User
    {
        $user = $firm->users()->make(['full_name' => $name, 'email' => $role.'@example.test', 'system_role' => $role]);
        $user->forceFill(['password' => app(AccountPasswords::class)->make('Yarrow!Sparrow77Tide')])->save();

        return $user->fresh();
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login/', ['email' => $user->email, 'password' => 'Yarrow!Sparrow77Tide'])->assertOk();
    }
}
