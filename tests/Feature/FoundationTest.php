<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_boots_and_runtime_tables_are_migrated(): void
    {
        $this->get('/up')->assertOk();
        foreach (['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }

    public function test_mysql_uses_innodb_and_case_sensitive_unicode(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('This assertion requires a disposable MySQL database.');
        }

        $table = DB::selectOne(
            'select engine as storage_engine, table_collation as collation_name from information_schema.tables where table_schema = database() and table_name = ?',
            ['sessions'],
        );

        $this->assertSame('InnoDB', $table->storage_engine);
        $this->assertSame('utf8mb4_0900_as_cs', $table->collation_name);
        $this->assertSame('+00:00', DB::selectOne('select @@session.time_zone as tz')->tz);
    }
}
