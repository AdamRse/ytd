<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Téléchargements (SPEC §DataModel).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('downloads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('url');
            $table->string('extractor');
            $table->string('source_id');
            $table->string('title');
            $table->json('options');
            $table->string('cache_key')->index();
            $table->string('status');
            $table->boolean('cancel_requested')->default(false);
            $table->float('progress')->nullable();
            $table->unsignedBigInteger('speed')->nullable();
            $table->unsignedInteger('eta')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->boolean('ephemeral')->default(false);
            $table->string('error')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('downloads');
    }
};
