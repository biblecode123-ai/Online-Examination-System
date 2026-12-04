<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Encryption\DecryptException;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 1. Add is_real_exam column to exam_categories table
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->boolean('is_real_exam')->default(false)->after('description');
            $table->string('encrypted_name', 191)->nullable()->after('is_real_exam');
            $table->text('encrypted_description')->nullable()->after('encrypted_name');
        });

        // 2. Encrypt existing real exam categories
        DB::table('exam_categories')
            ->where('is_real_exam', true)
            ->orderBy('id')
            ->chunk(500, function ($categories) {
                foreach ($categories as $category) {
                    // Check if already encrypted
                    if (!str_starts_with($category->name, 'eyJ')) {
                        DB::table('exam_categories')->where('id', $category->id)->update([
                            'name' => Crypt::encryptString($category->name),
                            'description' => $category->description ? Crypt::encryptString($category->description) : null,
                        ]);
                    }
                }
            });

        // 3. Create indexes for encrypted columns
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->index(['is_real_exam']);
            $table->index(['encrypted_name']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // 1. Remove indexes
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->dropIndex(['is_real_exam']);
            $table->dropIndex(['encrypted_name']);
        });

        // 2. Remove new columns
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->dropColumn(['encrypted_name', 'encrypted_description', 'is_real_exam']);
        });

        // 3. Decrypt real exam categories (restore original values)
        DB::table('exam_categories')
            ->where('is_real_exam', true)
            ->orderBy('id')
            ->chunk(500, function ($categories) {
                foreach ($categories as $category) {
                    if (str_starts_with($category->name, 'eyJ')) {
                        try {
                            DB::table('exam_categories')->where('id', $category->id)->update([
                                'name' => Crypt::decryptString($category->name),
                                'description' => $category->description ? Crypt::decryptString($category->description) : null,
                            ]);
                        } catch (DecryptException $e) {
                            // If decryption fails, keep encrypted and log error
                            \Log::error('Failed to decrypt category during rollback', [
                                'category_id' => $category->id,
                                'error' => $e->getMessage()
                            ]);
                        }
                    }
                }
            });
    }
};
