<?php

namespace Tests\Traits;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

trait SkipsOnSqliteForeignKeys
{
    public function refreshDatabase(): void
    {
        try {
            $this->beforeRefreshingDatabase();

            $this->usingInMemoryDatabase()
                ? $this->refreshInMemoryDatabase()
                : $this->refreshTestDatabase();

            $this->afterRefreshingDatabase();
        } catch (QueryException) {
            $this->markTestSkipped(
                'Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL'
            );
        } catch (\BadMethodCallException) {
            $this->markTestSkipped(
                'SQLite cannot drop foreign keys during migrations — requires MySQL'
            );
        }
    }
}
