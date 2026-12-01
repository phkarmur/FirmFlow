<?php

namespace Tests\Feature;

use App\Helpers\FirmDate;
use App\Http\Controllers\ApiPagination;
use App\Models\AuditLog;
use App\Services\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class CommonInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_checks_both_disks_and_returns_request_id(): void
    {
        $public = Storage::fake('public');
        $private = Storage::fake('local');

        foreach (['/healthz', '/healthz/'] as $url) {
            $this->get($url, ['X-Request-ID' => 'test.health'])
                ->assertOk()
                ->assertHeader('X-Request-ID', 'test.health')
                ->assertJsonPath('status', 'healthy')
                ->assertJsonPath('checks.database', 'ok')
                ->assertJsonPath('checks.storage', 'ok')
                ->assertJsonPath('checks.private_storage', 'ok')
                ->assertJsonPath('checks.smtp', 'ok (dev backend)');
        }

        $this->assertSame([], $public->allFiles());
        $this->assertSame([], $private->allFiles());
    }

    public function test_health_returns_503_without_exposing_database_error(): void
    {
        config(['app.debug' => false, 'session.driver' => 'database']);
        Storage::fake('public');
        Storage::fake('local');

        DB::listen(function (QueryExecuted $query): void {
            if ($query->sql === 'select 1 as probe') {
                throw new RuntimeException('private connection details');
            }
        });

        $this->get('/healthz')
            ->assertServiceUnavailable()
            ->assertJsonPath('status', 'unhealthy')
            ->assertJsonPath('checks.database', 'error (see server log)')
            ->assertDontSee('private connection details');
    }

    public function test_audit_records_persist_microseconds_and_reject_raw_mutations(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-26 09:30:00.123456', 'UTC'));
        $request = Request::create('/api/v1/tasks/', 'POST', server: [
            'REMOTE_ADDR' => '192.0.2.10',
            'HTTP_X_FORWARDED_FOR' => '192.0.2.99',
            'HTTP_USER_AGENT' => str_repeat('a', 550),
        ]);
        $firm = (string) Str::uuid();

        $entry = app(AuditTrail::class)->record(
            $firm, 'task.assign', 'Task', 42,
            oldValue: ['assigned_user' => null],
            newValue: ['assigned_user' => 'staff'],
            request: $request,
        )->fresh();

        $this->assertSame('42', $entry->entity_id);
        $this->assertSame($firm, $entry->firm_id);
        $this->assertSame(['assigned_user' => 'staff'], $entry->new_value);
        $this->assertSame('192.0.2.10', $entry->ip);
        $this->assertSame(500, strlen($entry->user_agent));
        $this->assertSame('123456', $entry->created_at->format('u'));

        $migration = require database_path('migrations/2026_11_26_000000_create_audit_log_table.php');
        $migration->up();

        foreach (['update', 'delete'] as $operation) {
            try {
                $rows = DB::table('common_auditlog')->where('id', $entry->id);
                $operation === 'update' ? $rows->update(['action' => 'changed']) : $rows->delete();
                $this->fail("Raw audit {$operation} must be refused.");
            } catch (QueryException $exception) {
                $this->assertStringContainsString('common_auditlog is append-only', $exception->getMessage());
            }
        }

        $this->assertSame('task.assign', $entry->fresh()->action);

        $this->expectException(LogicException::class);
        $entry->delete();
    }

    public function test_pagination_envelope_and_firm_local_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 20:01:00', 'UTC'));
        $this->assertSame('2026-11-26', FirmDate::today('Asia/Kolkata')->toDateString());
        $this->assertSame('2026-11-25', FirmDate::today('UTC')->toDateString());
        $this->assertSame('2026-11-26', FirmDate::today('invalid')->toDateString());

        $audit = app(AuditTrail::class);
        $firm = (string) Str::uuid();
        foreach ([1, 2, 3] as $id) {
            $audit->record($firm, 'task.assign', 'Task', $id);
        }

        $query = AuditLog::query()->where('firm_id', $firm)->orderBy('entity_id');
        $paginator = app(ApiPagination::class);
        $request = Request::create('https://firmflow.example/api/v1/audit/?page=last&page_size=2&search=har');
        $page = $paginator->paginate($request, $query, fn ($row) => $row->entity_id);

        $this->assertSame([
            'count' => 3,
            'total_pages' => 2,
            'current_page' => 2,
            'page_size' => 2,
            'next' => null,
            'previous' => 'https://firmflow.example/api/v1/audit/?page_size=2&search=har',
            'results' => ['3'],
        ], $page);

        $this->expectException(NotFoundHttpException::class);
        $paginator->paginate(Request::create('/api/v1/audit/?page=0'), $query, fn ($row) => $row->id);
    }
}
