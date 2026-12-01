<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * QIU Directory Hub import: each person keeps the hub's stable id, and a sync run says where it read from
 * (camsys or the directory). Adds columns only; nothing existing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->unsignedBigInteger('hub_id')->nullable()->unique()->after('id'));
        Schema::table('staff', fn (Blueprint $table) => $table->unsignedBigInteger('hub_id')->nullable()->unique()->after('id'));
        Schema::table('camsys_sync_runs', fn (Blueprint $table) => $table->string('source', 10)->default('camsys')->after('id'));
    }

    public function down(): void
    {
        Schema::table('camsys_sync_runs', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('staff', function (Blueprint $table) {
            $table->dropUnique(['hub_id']);
            $table->dropColumn('hub_id');
        });
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['hub_id']);
            $table->dropColumn('hub_id');
        });
    }
};
