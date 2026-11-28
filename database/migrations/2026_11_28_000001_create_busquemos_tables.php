<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tablas del MVP (plan, sección 6.2).
 * Nota: la tabla de vacantes se llama `vacancies` y no `jobs`,
 * porque Laravel ya usa `jobs` para la cola de tareas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();             // getonbrd, remotive, himalayas, linkedin_email...
            $t->string('name');                      // nombre para la atribución
            $t->string('method');                    // api | rss | email | manual | extension
            $t->string('group')->nullable();         // tarjeta del dashboard: "portales_remotos", etc.
            $t->boolean('active')->default(true);
            $t->timestamp('last_run_at')->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();
        });

        Schema::create('vacancies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id')->constrained()->cascadeOnDelete();
            $t->string('source_method');
            $t->string('external_id');
            $t->string('title');
            $t->string('company')->nullable();
            $t->string('location')->nullable();
            $t->string('work_mode')->nullable();     // remote | hybrid | onsite
            $t->json('country_restriction')->nullable();
            $t->decimal('salary_min', 14, 2)->nullable();
            $t->decimal('salary_max', 14, 2)->nullable();
            $t->string('currency', 3)->nullable();
            $t->string('salary_period')->nullable(); // month | year | hour
            $t->string('salary_text')->nullable();   // tal como aparece en la fuente
            $t->decimal('salary_cop_month', 14, 2)->nullable(); // calculado por el código
            $t->string('job_type')->nullable();
            $t->string('seniority')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->longText('description')->nullable();
            $t->string('description_hash', 64)->nullable();
            $t->text('url');
            $t->string('normalized_url', 512)->index();
            $t->string('dedup_key')->index();        // empresa + cargo + modalidad normalizados
            $t->json('benefits')->nullable();
            $t->json('tags')->nullable();
            $t->boolean('partial')->default(false);
            $t->boolean('passed_filters')->default(true);
            $t->text('discard_reason')->nullable();
            $t->json('alerts')->nullable();
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at');
            $t->timestamp('removed_at')->nullable(); // ya no está publicada en la fuente
            $t->timestamps();

            $t->unique(['source_id', 'external_id']);
            $t->index(['passed_filters', 'removed_at']);
        });

        Schema::create('vacancy_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vacancy_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source_id')->constrained()->cascadeOnDelete();
            $t->string('external_id')->nullable();
            $t->text('url');
            $t->timestamps();

            $t->unique(['vacancy_id', 'source_id']);
        });

        Schema::create('vacancy_evaluations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vacancy_id')->constrained()->cascadeOnDelete();
            $t->string('provider');                  // code | claude | openai | manual
            $t->string('model')->nullable();
            $t->string('description_hash', 64)->nullable(); // nunca se evalúa dos veces el mismo texto
            $t->unsignedTinyInteger('grade_role')->nullable();
            $t->text('evidence_role')->nullable();
            $t->unsignedTinyInteger('grade_level')->nullable();
            $t->text('evidence_level')->nullable();
            $t->unsignedTinyInteger('grade_growth')->nullable();
            $t->text('evidence_growth')->nullable();
            $t->json('benefits')->nullable();
            $t->json('requirements_met')->nullable();
            $t->json('requirements_missing')->nullable();
            $t->decimal('points_a', 5, 2);
            $t->decimal('points_b', 5, 2)->nullable();
            $t->decimal('points_c', 5, 2)->nullable();
            $t->decimal('points_d', 5, 2)->nullable();
            $t->decimal('points_e', 5, 2);
            $t->decimal('points_f', 5, 2);
            $t->decimal('total', 5, 2);
            $t->decimal('max_possible', 5, 2);
            $t->boolean('complete')->default(false);
            $t->boolean('salary_assumed')->default(false);
            $t->string('decision')->nullable();
            $t->json('alerts')->nullable();
            $t->boolean('is_current')->default(true);
            $t->timestamps();

            $t->index(['vacancy_id', 'is_current']);
        });

        Schema::create('applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('vacancy_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('pendiente'); // pendiente, aplicada, en_proceso, entrevista, oferta, rechazada, retirada
            $t->string('title');                     // copia, por si la vacante desaparece
            $t->string('company')->nullable();
            $t->text('url')->nullable();
            $t->date('applied_at')->nullable();
            $t->string('cv_used')->nullable();
            $t->string('next_action')->nullable();
            $t->date('next_action_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('agent_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('running'); // running | ok | failed
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('fetched')->default(0);
            $t->unsignedInteger('created')->default(0);
            $t->unsignedInteger('updated')->default(0);
            $t->unsignedInteger('discarded')->default(0);
            $t->unsignedInteger('removed')->default(0);
            $t->text('error')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_runs');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('vacancy_evaluations');
        Schema::dropIfExists('vacancy_links');
        Schema::dropIfExists('vacancies');
        Schema::dropIfExists('sources');
    }
};
