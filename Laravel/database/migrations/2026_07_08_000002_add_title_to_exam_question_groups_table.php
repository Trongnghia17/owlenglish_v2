<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('exam_question_groups', 'title')) {
            return;
        }

        Schema::table('exam_question_groups', function (Blueprint $table) {
            $table->string('title')->nullable()->after('exam_section_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('exam_question_groups', 'title')) {
            return;
        }

        Schema::table('exam_question_groups', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};
