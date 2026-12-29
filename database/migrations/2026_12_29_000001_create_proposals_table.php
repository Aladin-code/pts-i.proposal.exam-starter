<?php

declare(strict_types=1);

use App\Enums\ProposalStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->text('description');
            $table->string('grant_type');
            $table->string('division');
            $table->string('status')->default(ProposalStatus::Draft->value);
            $table->foreignId('proponent_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_senior_officer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_project_manager_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};
