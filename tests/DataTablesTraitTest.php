<?php

use GislerCMS\Controller\Admin\Api\Stats\DataTablesTrait;
use PHPUnit\Framework\TestCase;
use Slim\Http\Environment;
use Slim\Http\Request;

final class DataTablesTraitTest extends TestCase
{
    const COLUMNS = [
        'session_id' => '`s`.`session_id`',
        'user_agent' => '`s`.`user_agent`'
    ];

    private object $tables;

    protected function setUp(): void
    {
        // exposes the protected methods of the trait
        $this->tables = new class {
            use DataTablesTrait {
                getOrderBy as public;
                getLimit as public;
                getSearch as public;
                getDraw as public;
                escape as public;
            }
        };
    }

    private function request(array $query): Request
    {
        return Request::createFromEnvironment(Environment::mock(['QUERY_STRING' => http_build_query($query)]));
    }

    private function orderRequest(mixed $data, mixed $dir): Request
    {
        return $this->request([
            'columns' => [['data' => 'session_id'], ['data' => $data]],
            'order' => [['column' => 1, 'dir' => $dir]]
        ]);
    }

    public function testOrderByUsesMappedColumnAndDirection(): void
    {
        $this->assertSame('`s`.`user_agent` DESC', $this->tables->getOrderBy($this->orderRequest('user_agent', 'desc'), self::COLUMNS, 'session_id'));
        $this->assertSame('`s`.`user_agent` ASC', $this->tables->getOrderBy($this->orderRequest('user_agent', 'asc'), self::COLUMNS, 'session_id'));
    }

    public function testOrderByFallsBackForUnknownColumns(): void
    {
        $request = $this->orderRequest('session_id, (SELECT password FROM cms__user)', 'asc');
        $this->assertSame('`s`.`session_id` ASC', $this->tables->getOrderBy($request, self::COLUMNS, 'session_id'));
    }

    public function testOrderByFallsBackForUnknownDirections(): void
    {
        $request = $this->orderRequest('user_agent', 'desc, (SELECT password FROM cms__user)');
        $this->assertSame('`s`.`user_agent` ASC', $this->tables->getOrderBy($request, self::COLUMNS, 'session_id'));
    }

    public function testOrderByHandlesMissingOrMalformedParameters(): void
    {
        $this->assertSame('`s`.`session_id` ASC', $this->tables->getOrderBy($this->request([]), self::COLUMNS, 'session_id'));
        $this->assertSame('`s`.`session_id` ASC', $this->tables->getOrderBy($this->request(['order' => 'x', 'columns' => 'y']), self::COLUMNS, 'session_id'));
        $this->assertSame('`s`.`session_id` ASC', $this->tables->getOrderBy($this->request(['order' => [['column' => 5]]]), self::COLUMNS, 'session_id'));
        $this->assertSame('`s`.`session_id` ASC', $this->tables->getOrderBy($this->orderRequest(['user_agent'], ['desc']), self::COLUMNS, 'session_id'));
    }

    public function testLimitIsClamped(): void
    {
        $this->assertSame('LIMIT 20, 25', $this->tables->getLimit($this->request(['start' => 20, 'length' => 25])));
        $this->assertSame('LIMIT 0, 10', $this->tables->getLimit($this->request(['start' => -5, 'length' => 1000])));
        // only the leading number of a value is used
        $this->assertSame('LIMIT 1, 10', $this->tables->getLimit($this->request(['start' => '1; DROP TABLE x', 'length' => -1])));
    }

    public function testSearchAndDraw(): void
    {
        $this->assertSame('%firefox%', $this->tables->getSearch($this->request(['search' => ['value' => 'firefox']])));
        $this->assertSame('%%', $this->tables->getSearch($this->request(['search' => 'firefox'])));
        $this->assertSame('%%', $this->tables->getSearch($this->request([])));
        $this->assertSame(3, $this->tables->getDraw($this->request(['draw' => '3<script>'])));
    }

    public function testEscape(): void
    {
        $this->assertSame('&lt;img src=x onerror=&quot;alert(1)&quot;&gt;', $this->tables->escape('<img src=x onerror="alert(1)">'));
    }
}
