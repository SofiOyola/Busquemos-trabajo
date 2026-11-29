<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacancies', function (Blueprint $t) {
            // Deduplicación: si la misma vacante llega por otra fuente, apunta a la original.
            $t->foreignId('duplicate_of_id')->nullable()->after('source_id')->constrained('vacancies')->nullOnDelete();
            $t->boolean('salary_period_inferred')->default(false)->after('salary_period');
        });

        Schema::table('vacancy_evaluations', function (Blueprint $t) {
            $t->unsignedTinyInteger('years_experience_required')->nullable()->after('evidence_growth');
            $t->text('error')->nullable()->after('alerts');
        });

        // Correos ya procesados. Solo el id del mensaje: nunca el cuerpo del correo.
        Schema::create('email_messages', function (Blueprint $t) {
            $t->id();
            $t->string('message_id')->unique();
            $t->string('sender')->nullable();       // linkedin, computrabajo, ...
            $t->timestamp('received_at')->nullable();
            $t->unsignedSmallInteger('vacancies_found')->default(0);
            $t->string('status')->default('ok');    // ok | revisar
            $t->text('note')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_messages');
        Schema::table('vacancy_evaluations', fn (Blueprint $t) => $t->dropColumn(['years_experience_required', 'error']));
        Schema::table('vacancies', function (Blueprint $t) {
            $t->dropConstrainedForeignId('duplicate_of_id');
            $t->dropColumn('salary_period_inferred');
        });
    }
};
