<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings\Tests\Fixtures;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as SchemaFacade;

/**
 * The fixture tables. The ratings table comes from the package migration.
 */
final class Schema
{
    public static function create(): void
    {
        foreach (['users', 'bots', 'posts', 'comments', 'products', 'courses', 'broken_scales'] as $name) {
            SchemaFacade::create($name, function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        foreach (['soft_deletable_posts', 'soft_deletable_members'] as $name) {
            SchemaFacade::create($name, function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        SchemaFacade::create('uuid_models', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('code_models', function (Blueprint $table) {
            $column = $table->string('id', 64)->primary();

            // Keys that differ only by case are different rows, on MySQL too.
            $connection = DB::connection();

            if ($connection instanceof Connection && $connection->getDriverName() === 'mysql') {
                $column->collation('utf8mb4_bin');
            }

            $table->string('name')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('ulid_models', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->string('name')->nullable();
            $table->timestamps();
        });
    }
}
