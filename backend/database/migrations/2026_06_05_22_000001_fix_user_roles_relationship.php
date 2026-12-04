<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Add role_id column
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('password')->constrained('roles')->onDelete('set null');
        });

        // 2. Map existing string roles to role_ids
        $roles = DB::table('roles')->pluck('id', 'slug');

        DB::table('users')->where('role', 'admin')->update(['role_id' => $roles['admin'] ?? 1]);
        DB::table('users')->where('role', 'encoder')->update(['role_id' => $roles['encoder'] ?? 2]);
        DB::table('users')->where('role', 'teacher')->update(['role_id' => $roles['teacher'] ?? 3]);
        DB::table('users')->where('role', 'student')->update(['role_id' => $roles['student'] ?? 4]);

        // 3. Drop the redundant 'role' string column
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });

        // 4. Drop the Many-to-Many pivot table as requested (system is now Many-to-One)
        Schema::dropIfExists('role_user');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'encoder', 'student', 'teacher'])->default('student')->after('password');
        });

        // Inverse mapping
        $roles = DB::table('roles')->pluck('slug', 'id');
        foreach ($roles as $id => $slug) {
            DB::table('users')->where('role_id', $id)->update(['role' => $slug]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
        });

        // Recreate role_user pivot table
        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'user_id']);
            $table->timestamps();
        });
    }
};
