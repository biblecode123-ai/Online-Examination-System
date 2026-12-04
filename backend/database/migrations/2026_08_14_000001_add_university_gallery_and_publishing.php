<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // University gallery — multiple images per university.
        if (!Schema::hasTable('university_galleries')) {
            Schema::create('university_galleries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('university_id')->constrained()->cascadeOnDelete();
                $table->string('image_url');
                $table->string('caption')->nullable();
                $table->string('alt_text')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // Reviews — title + helpful counter.
        if (!Schema::hasColumn('university_reviews', 'title')) {
            Schema::table('university_reviews', function (Blueprint $table) {
                $table->string('title')->nullable()->after('rating');
            });
        }
        if (!Schema::hasColumn('university_reviews', 'helpful_count')) {
            Schema::table('university_reviews', function (Blueprint $table) {
                $table->unsignedInteger('helpful_count')->default(0)->after('review');
            });
        }

        // Universities — publishing state + established year (statistics).
        if (!Schema::hasColumn('universities', 'is_published')) {
            Schema::table('universities', function (Blueprint $table) {
                $table->boolean('is_published')->default(true)->after('general_notes');
            });
        }
        if (!Schema::hasColumn('universities', 'established_year')) {
            Schema::table('universities', function (Blueprint $table) {
                $table->unsignedSmallInteger('established_year')->nullable()->after('is_published');
            });
        }

        // Campuses — richer address/location/description fields the frontend
        // Campus cards already render.
        foreach ([
            'address' => 'string',
            'latitude' => 'decimal',
            'longitude' => 'decimal',
            'description' => 'text',
            'facilities' => 'text',
            'map_url' => 'string',
            'sort_order' => 'unsignedInteger',
        ] as $column => $type) {
            if (!Schema::hasColumn('campuses', $column)) {
                Schema::table('campuses', function (Blueprint $table) use ($column, $type) {
                    if ($type === 'decimal') {
                        $table->decimal($column, 10, 7)->nullable();
                    } else {
                        $table->{$type}($column)->nullable();
                    }
                });
            }
        }

        // Travel routes — free-form tips + estimated cost.
        if (!Schema::hasColumn('travel_routes', 'travel_tips')) {
            Schema::table('travel_routes', function (Blueprint $table) {
                $table->text('travel_tips')->nullable()->after('estimated_duration');
            });
        }
        if (!Schema::hasColumn('travel_routes', 'estimated_cost')) {
            Schema::table('travel_routes', function (Blueprint $table) {
                $table->decimal('estimated_cost', 10, 2)->nullable()->after('travel_tips');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('university_galleries');

        Schema::table('university_reviews', function (Blueprint $table) {
            foreach (['title', 'helpful_count'] as $column) {
                if (Schema::hasColumn('university_reviews', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('universities', function (Blueprint $table) {
            foreach (['is_published', 'established_year'] as $column) {
                if (Schema::hasColumn('universities', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        foreach (['address', 'latitude', 'longitude', 'description', 'facilities', 'map_url', 'sort_order'] as $column) {
            if (Schema::hasColumn('campuses', $column)) {
                Schema::table('campuses', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }

        foreach (['travel_tips', 'estimated_cost'] as $column) {
            if (Schema::hasColumn('travel_routes', $column)) {
                Schema::table('travel_routes', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
