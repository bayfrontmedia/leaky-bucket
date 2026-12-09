<?php

namespace Bayfront\LeakyBucket\Tests\Adapters;

use Bayfront\LeakyBucket\AdapterException;
use Bayfront\LeakyBucket\Adapters\PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The PDO adapter uses MySQL/MariaDB syntax, so the database is mocked.
 */
class PDOTest extends TestCase
{

    /**
     * @var \PDO&MockObject
     */
    private \PDO $pdo;

    /**
     * @var PDOStatement&MockObject
     */
    private PDOStatement $stmt;

    private PDO $adapter;

    protected function setUp(): void
    {

        $this->pdo = $this->createMock(\PDO::class);
        $this->stmt = $this->createMock(PDOStatement::class);

        $this->pdo->expects($this->once())->method('setAttribute')
            ->with(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $this->adapter = new PDO($this->pdo, 'table');

    }

    public function testSaveUsesUniquePlaceholders(): void
    {

        $this->pdo->expects($this->once())->method('prepare')
            ->with($this->callback(function (string $sql): bool {
                return 1 === substr_count($sql, ':contents,') + substr_count($sql, ':contents)')
                    && str_contains($sql, ':contents_update');
            }))
            ->willReturn($this->stmt);

        $this->stmt->expects($this->once())->method('execute')->with([
            ':id' => 'id',
            ':contents' => 'contents',
            ':contents_update' => 'contents'
        ]);

        $this->adapter->save('id', 'contents');

    }

    public function testSaveWrapsPDOException(): void
    {

        $this->pdo->method('prepare')->willReturn($this->stmt);
        $this->stmt->method('execute')->willThrowException(new PDOException('Error'));

        $this->expectException(AdapterException::class);

        $this->adapter->save('id', 'contents');

    }

    public function testReadReturnsContents(): void
    {

        $this->pdo->method('prepare')->willReturn($this->stmt);
        $this->stmt->method('fetchColumn')->willReturn('contents');

        $this->assertSame('contents', $this->adapter->read('id'));

    }

    public function testReadMissingReturnsEmptyString(): void
    {

        $this->pdo->method('prepare')->willReturn($this->stmt);
        $this->stmt->method('fetchColumn')->willReturn(false);

        $this->assertSame('', $this->adapter->read('id'));

    }

    public function testReadWrapsPDOException(): void
    {

        $this->pdo->method('prepare')->willThrowException(new PDOException('Error'));

        $this->expectException(AdapterException::class);

        $this->adapter->read('id');

    }

    public function testExists(): void
    {

        $this->pdo->expects($this->exactly(2))->method('prepare')
            ->with($this->stringContains('SELECT 1 FROM table'))
            ->willReturn($this->stmt);

        $this->stmt->method('fetchColumn')->willReturnOnConsecutiveCalls(1, false);

        $this->assertTrue($this->adapter->exists('id'));
        $this->assertFalse($this->adapter->exists('id'));

    }

    public function testExistsReturnsFalseOnPDOException(): void
    {

        $this->pdo->method('prepare')->willThrowException(new PDOException('Error'));

        $this->assertFalse($this->adapter->exists('id'));

    }

    public function testDeleteMissingThrowsAdapterException(): void
    {

        $this->pdo->method('prepare')->willReturn($this->stmt);
        $this->stmt->method('rowCount')->willReturn(0);

        $this->expectException(AdapterException::class);

        $this->adapter->delete('id');

    }

    public function testUpWrapsPDOException(): void
    {

        $this->pdo->method('prepare')->willThrowException(new PDOException('Error'));

        $this->expectException(AdapterException::class);

        $this->adapter->up();

    }

}
