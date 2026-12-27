<?php

namespace Tests\Unit;

use App\Modules\Products\Models\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSyncObserverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite_sync_primary');
        Config::set('database.connections.sqlite_sync_primary', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        DB::purge('sqlite_sync_primary');

        Config::set('database.connections.mysql_read', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        DB::purge('mysql_read');

        Schema::connection('sqlite_sync_primary')->create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::connection('mysql_read')->create('products', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function test_it_upserts_created_and_updated_models_and_deletes_them_from_the_read_database(): void
    {
        $product = Product::create(['name' => 'First name']);
        $this->assertSame(
            'First name',
            DB::connection('mysql_read')->table('products')->where('id', $product->getKey())->value('name'),
        );

        $product->update(['name' => 'Updated name']);
        $this->assertSame(
            'Updated name',
            DB::connection('mysql_read')->table('products')->where('id', $product->getKey())->value('name'),
        );

        $id = $product->getKey();
        $product->delete();
        $this->assertDatabaseMissing('products', ['id' => $id], 'mysql_read');
    }
}
