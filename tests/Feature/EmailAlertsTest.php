<?php

namespace Tests\Feature;

use App\Models\EmailMessage;
use App\Models\Source;
use App\Models\Vacancy;
use App\Services\Email\MailboxReader;
use App\Services\Email\Parsers\ComputrabajoAlertParser;
use App\Services\Email\Parsers\LinkedInAlertParser;
use App\Services\Email\RawEmail;
use App\Services\Import\SourceRegistry;
use App\Services\Scoring\AlertDetector;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailAlertsTest extends TestCase
{
    use RefreshDatabase;

    private static function email(string $id, string $from, string $fixture): RawEmail
    {
        return new RawEmail($id, $from, 'Alerta', CarbonImmutable::parse('2026-11-28 07:00'), file_get_contents(base_path("tests/Fixtures/emails/{$fixture}.html")));
    }

    private function mailbox(array $emails): void
    {
        config(['busquemos.email.enabled' => true]);
        $this->app->instance(MailboxReader::class, new class($emails) implements MailboxReader
        {
            public function __construct(private array $emails) {}

            public function fetch(int $sinceDays): iterable
            {
                return $this->emails;
            }
        });
    }

    public function test_parser_de_linkedin(): void
    {
        $jobs = (new LinkedInAlertParser)->parse(self::email('1', 'jobalerts-noreply@linkedin.com', 'linkedin'));

        $this->assertCount(3, $jobs);
        $this->assertSame('Desarrolladora Backend Junior (Laravel)', $jobs[0]->title);
        $this->assertSame('Ficticia Labs', $jobs[0]->company);
        $this->assertSame('hybrid', $jobs[0]->workMode);
        $this->assertStringContainsString('Bucaramanga', $jobs[0]->location);
        $this->assertSame([3_800_000.0, 'COP', 'month'], [$jobs[0]->salaryMin, $jobs[0]->currency, $jobs[0]->salaryPeriod]);
        $this->assertSame('https://www.linkedin.com/jobs/view/4100000001/', $jobs[0]->url); // sin rastreo
        $this->assertTrue($jobs[0]->partial);
        $this->assertSame('email', $jobs[0]->sourceMethod);

        $this->assertSame('remote', $jobs[1]->workMode);
        $this->assertNull($jobs[1]->salaryMin);
        $this->assertSame('onsite', $jobs[2]->workMode);
    }

    public function test_parser_de_computrabajo_lee_pesos(): void
    {
        $jobs = (new ComputrabajoAlertParser)->parse(self::email('2', 'alertas@computrabajo.com', 'computrabajo'));

        $this->assertCount(2, $jobs);
        $this->assertSame('Desarrollador junior PHP', $jobs[0]->title);
        $this->assertSame('Empresa Ficticia Santander S.A.S.', $jobs[0]->company);
        $this->assertSame([3_200_000.0, 'COP', 'month'], [$jobs[0]->salaryMin, $jobs[0]->currency, $jobs[0]->salaryPeriod]);
        $this->assertSame('remote', $jobs[0]->workMode);
        $this->assertStringNotContainsString('utm_', $jobs[0]->url);
        $this->assertSame('AB12CD34EF56AB12CD34EF56AB12CD34', $jobs[0]->externalId);
    }

    public function test_importa_correos_aplica_filtros_y_no_lee_dos_veces(): void
    {
        $this->mailbox([
            self::email('<a@linkedin>', 'jobalerts-noreply@linkedin.com', 'linkedin'),
            self::email('<b@computrabajo>', 'alertas@computrabajo.com', 'computrabajo'),
            new RawEmail('<c@otro>', 'news@otro-portal.com', 'Promo', null, '<p>Sin vacantes</p>'),
        ]);

        $this->artisan('jobs:import', ['--source' => ['email'], '--show' => 0])->assertSuccessful();

        $this->assertSame(5, Vacancy::count());
        $this->assertEqualsCanonicalizing(['email', 'linkedin', 'computrabajo'], Source::pluck('key')->all());
        $this->assertSame('linkedin', Source::where('key', 'linkedin')->value('group'));

        $hybrid = Vacancy::where('external_id', '4100000001')->firstOrFail();
        $this->assertTrue($hybrid->passed_filters);                           // híbrida en Bucaramanga
        $this->assertContains(AlertDetector::PARTIAL, $hybrid->alerts);

        $this->assertStringContainsString('F2', Vacancy::where('external_id', '4100000003')->value('discard_reason')); // presencial
        $this->assertStringContainsString('F1', Vacancy::where('title', 'Auxiliar de sistemas')->value('discard_reason')); // 1,6 M

        $this->assertSame('revisar', EmailMessage::where('message_id', '<c@otro>')->value('status'));
        $this->assertNull(EmailMessage::first()->getAttribute('body')); // no se guarda el contenido

        // Segunda ejecución: los mismos correos no se procesan de nuevo ni se marcan retiradas.
        $this->artisan('jobs:import', ['--source' => ['email'], '--show' => 0])->assertSuccessful();
        $this->assertSame(3, EmailMessage::count());
        $this->assertSame(0, Vacancy::whereNotNull('removed_at')->count());
    }

    public function test_sin_credenciales_imap_el_correo_no_se_activa(): void
    {
        config(['busquemos.email.enabled' => false]);
        $this->assertNotContains('email', app(SourceRegistry::class)->keys());
    }
}
