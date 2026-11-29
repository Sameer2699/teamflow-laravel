
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_activities', function (Blueprint $table) {
            // Keep the project reference after task deletion.
            $table->foreignId('project_id')
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();

            // Preserve activity records when a task is deleted.
            $table->dropForeign(['task_id']);
            $table->unsignedBigInteger('task_id')
                ->nullable()
                ->change();

            $table->foreign('task_id')
                ->references('id')
                ->on('tasks')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('task_activities', function (Blueprint $table) {
            $table->dropForeign(['task_id']);
            $table->dropForeign(['project_id']);
            $table->dropColumn('project_id');

            $table->unsignedBigInteger('task_id')
                ->nullable(false)
                ->change();

            $table->foreign('task_id')
                ->references('id')
                ->on('tasks')
                ->cascadeOnDelete();
        });
    }
};
