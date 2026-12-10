<?php

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', __DIR__ . '/../');
}
if (!defined('APPPATH')) {
    define('APPPATH', __DIR__ . '/../application/');
}
require_once __DIR__ . '/../application/libraries/ApiSafety.php';

class TestApiSafety extends TestCase
{
    protected function setUp(): void
    {
        ApiSafety::configure([
            'default_page_size' => 10,
            'max_page_size' => 100,
            'bulk_insert_limit' => 3,
            'bulk_update_limit' => 2,
        ]);
    }

    public function testClampPageLimit(): void
    {
        $this->assertSame(10, ApiSafety::clampPageLimit(0, 10));
        $this->assertSame(50, ApiSafety::clampPageLimit(50, 10));
        $this->assertSame(100, ApiSafety::clampPageLimit(500, 10));
    }

    public function testBulkInsertLimit(): void
    {
        ApiSafety::assertBulkInsertCount(3);
        $this->expectException(\dbAPI\API\Exception::class);
        ApiSafety::assertBulkInsertCount(4);
    }

    public function testApplyQueryTimeoutUsesMariaDbVariable(): void
    {
        $db = new class {
            public string $dbdriver = 'mysqli';
            public bool $db_debug = true;
            /** @var list<string> */
            public array $queries = [];

            public function version(): string
            {
                return '10.11.6-MariaDB';
            }

            public function query(string $sql)
            {
                $this->queries[] = $sql;
                return true;
            }
        };

        ApiSafety::applyQueryTimeout($db, ['dbdriver' => 'mysqli', 'query_timeout_seconds' => 60]);

        $this->assertSame(['SET SESSION max_statement_time = 60'], $db->queries);
        $this->assertTrue($db->db_debug);
    }

    public function testApplyQueryTimeoutUsesMysqlVariable(): void
    {
        $db = new class {
            public string $dbdriver = 'mysqli';
            public bool $db_debug = true;
            /** @var list<string> */
            public array $queries = [];

            public function version(): string
            {
                return '8.0.36';
            }

            public function query(string $sql)
            {
                $this->queries[] = $sql;
                return true;
            }
        };

        ApiSafety::applyQueryTimeout($db, ['dbdriver' => 'mysqli', 'query_timeout_seconds' => 60]);

        $this->assertSame(['SET SESSION max_execution_time = 60000'], $db->queries);
        $this->assertTrue($db->db_debug);
    }
}
