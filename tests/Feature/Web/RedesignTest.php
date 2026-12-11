<?php

use App\Domain\Extraction\ContractExtractor;
use App\Enums\ContractStatus;
use App\Enums\ExtractionStatus;
use App\Livewire\ContractsTable;
use App\Livewire\DocumentsTable;
use App\Livewire\ExtractionWatcher;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contracts\ContractAnalyzer;
use App\Support\UploadLimits;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| Etapa 7: the redesigned interface (Livewire + Tailwind). Same services and
| rules as before; these tests check what each screen shows and that every
| asset is local.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TaxParameterSeeder::class);
    BrasilApiFake::answer(BrasilApiFake::company());
    app()->instance(ContractExtractor::class, FakeContractExtractor::with());
    $this->travelTo(Carbon::parse('2026-12-11 10:00:00'));

    $this->tenant = Tenant::factory()->create(['legal_name' => 'Prefeitura Municipal de Teste']);
    $this->user = User::factory()->for($this->tenant)->create();
});

/** A document of the current tenant in a draft, without going through the upload. */
function redesignDocument(ExtractionStatus $status): ContractDocument
{
    $contract = new Contract;
    $contract->forceFill(['status' => ContractStatus::Draft])->save();

    return ContractDocument::create([
        'contract_id' => $contract->id,
        'original_name' => 'contrato.pdf',
        'disk' => 'local',
        'path' => 'tenants/x/contract-documents/a.pdf',
        'size' => 1000,
        'mime_type' => 'application/pdf',
        'sha256' => hash('sha256', (string) microtime(true)),
        'extraction_status' => $status,
    ]);
}

describe('layout and assets', function () {
    it('signs in on a two-column page: art on the left, form on the right', function () {
        $this->get('/entrar')->assertOk()
            ->assertSeeInOrder(['Sobre o Equilibra.gov', 'Carga tributária efetiva', 'Entrar', 'E-mail', 'Senha'])
            ->assertSee(asset('css/app.css'), false)
            ->assertDontSee('fonts.googleapis', false);
    });

    it('has a collapsible side menu, a skip link and only local scripts', function () {
        signIn();
        $html = $this->get('/como-usar')->assertOk()
            ->assertSee('Pular para o conteúdo')
            ->assertSee('id="menu-lateral"', false)
            ->assertSee('Recolher menu')
            ->assertSee('id="nav-upload"', false)
            ->assertSee('aria-current="page"', false)
            ->getContent();

        preg_match_all('/<(?:script|link)[^>]+(?:src|href)="([^"]+)"/', $html, $m);
        foreach ($m[1] as $url) {
            expect(str_starts_with($url, url('/')) || str_starts_with($url, '/'))->toBeTrue("Recurso externo: {$url}");
        }
    });

    it('ships the libraries, fonts and icons locally, with their licenses', function () {
        foreach (['vendor/chartjs/chart.umd.js', 'vendor/chartjs/LICENSE.md', 'vendor/driverjs/driver.js.iife.js', 'vendor/driverjs/driver.css', 'vendor/driverjs/LICENSE',
            'fonts/inter-latin-wght-normal.woff2', 'fonts/sora-latin-wght-normal.woff2', 'fonts/LICENSE-inter.txt', 'fonts/LICENSE-sora.txt', 'css/app.css', 'js/dashboard.js', 'js/onboarding.js'] as $file) {
            expect(public_path($file))->toBeFile();
        }
        expect(resource_path('svg/lucide/LICENSE'))->toBeFile()
            ->and(file_get_contents(public_path('css/app.css')))->toContain('Inter Variable')->not->toContain('@tailwind');
    });

    it('runs the Livewire updates behind the same session and tenant middleware', function () {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => str_ends_with((string) $r->getName(), 'livewire.update'));

        expect($route->gatherMiddleware())->toContain('auth', 'tenant');
    });
});

describe('dashboard', function () {
    it('shows the KPIs, the potential saving net of the instruction cost and the chart data', function () {
        webAnalyzedContract($this->tenant, '015/2024');
        webAnalyzedContract($this->tenant, '016/2024');
        app(TenantContext::class)->runAs($this->tenant, fn () => tap(new Contract, fn ($c) => $c->forceFill(['status' => ContractStatus::Draft])->save()));
        signIn();

        $response = $this->get('/')->assertOk()
            ->assertSeeInOrder(['Contratos cadastrados', '3', 'Analisados', '2', 'Aguardando conferência', '1'])
            ->assertSee('data-testid="soma-reduzir_de_oficio">−R$ 70.432,72', false)
            // 2 × (R$ 35.216,36 − R$ 13.910,40)
            ->assertSee('data-testid="kpi-economia">R$ 42.611,92', false)
            ->assertSee(asset('vendor/chartjs/chart.umd.js'), false)
            ->assertSee('id="chart-verdicts"', false)
            ->assertSee('Ver os dados em tabela');

        preg_match('#<script type="application/json" id="dashboard-data">(.*?)</script>#s', $response->getContent(), $m);
        $data = json_decode($m[1], true);
        expect(collect($data['verdicts'])->firstWhere('category', 'reduzir_de_oficio')['count'])->toBe(2)
            ->and(collect($data['verdicts'])->firstWhere('category', 'faltam_dados')['count'])->toBe(1)
            ->and($data['top'])->toHaveCount(2)
            ->and($data['top'][0]['amount'])->toBe('-35216.36')
            ->and($data['monthly'])->toHaveCount(12)
            ->and(end($data['monthly']))->toMatchArray(['month' => '2026-12', 'label' => 'dez/26', 'count' => 2])
            ->and($data['regimes'])->toBe([['label' => 'Lucro real', 'count' => 2]]);
    });

    it('lists what needs attention, with the countdown to 31/12/2026 (recommended) and 16/10/2027 (legal)', function () {
        webAnalyzedContract($this->tenant);
        $missing = webAnalyzedContract($this->tenant, '020/2025');
        app(TenantContext::class)->runAs($this->tenant, function () use ($missing) {
            $missing->update(['iss_rate' => null, 'materials_share' => null]);
            app(ContractAnalyzer::class)->run($missing->refresh());
        });
        signIn();

        $days = (int) Carbon::today()->diffInDays(Carbon::parse('2027-10-16'), false);
        $this->get('/')->assertOk()
            ->assertSee('Precisa da sua atenção')
            ->assertSeeInOrder(['Faltam dados (1)', '020/2025', 'Ainda não é possível dizer quem age'])
            ->assertSeeInOrder(['data-testid="prazo-instrucao"', '20', 'até 31/12/2026', 'faltam 20 dias', 'Recomendado (não é prazo legal)'], false)
            ->assertSeeInOrder(['data-testid="prazo-aditivo_jornada"', (string) $days, 'até 16/10/2027', "faltam {$days} dias", 'Prazo legal'], false);
    });

    it('tracks the progress of the public body up to the first report opened', function () {
        $contract = webAnalyzedContract($this->tenant);
        signIn();

        $this->get('/')->assertSee('data-testid="progresso">4 de 5', false)
            ->assertSee('data-step="relatorio" data-done="nao"', false);

        $this->get("/contratos/{$contract->id}/relatorio")->assertOk();
        expect($this->tenant->refresh()->first_report_viewed_at)->not->toBeNull();

        $this->get('/')->assertSee('data-testid="progresso">5 de 5', false)
            ->assertSee('data-step="relatorio" data-done="sim"', false);
    });

    it('explains the next step when the public body has nothing yet', function () {
        signIn();

        $this->get('/')->assertOk()
            ->assertSee('Comece pelo primeiro contrato')
            ->assertSee('data-testid="progresso">0 de 5', false)
            ->assertDontSee('id="chart-verdicts"', false);
        $this->get('/contratos')->assertOk()->assertSee('Nenhum contrato ainda');
        $this->get('/documentos')->assertOk()->assertSee('Nenhum documento enviado ainda');
    });
});

describe('onboarding and help', function () {
    it('opens the guided tour on the first access only, and again on request', function () {
        signIn();

        $this->get('/')->assertSee(asset('js/onboarding.js'), false)->assertSee(asset('vendor/driverjs/driver.js.iife.js'), false);
        $this->post('/guia/concluido')->assertNoContent();
        expect($this->user->refresh()->onboarded_at)->not->toBeNull();

        $this->get('/')->assertDontSee(asset('js/onboarding.js'), false);
        $this->get('/?tour=1')->assertSee(asset('js/onboarding.js'), false);
    });

    it('explains the flow step by step, the verdicts and the glossary', function () {
        signIn();

        $this->get('/como-usar')->assertOk()
            ->assertSeeInOrder(['Envie os documentos', 'Confira campo a campo', 'Marque como conferido e analise', 'Siga o relatório'])
            ->assertSee('Reduzir de ofício')->assertSee('Aguardar pedido')
            ->assertSee('id="glossario-cbs"', false)
            ->assertSee('id="glossario-ibs"', false)
            ->assertSee('id="glossario-redutor"', false)
            ->assertSee('id="glossario-virada"', false)
            ->assertSee('id="glossario-cumulativo"', false)
            ->assertSee('id="glossario-6x1"', false)
            ->assertSee('R$ 13.910,40');
    });
});

describe('contract page', function () {
    it('opens on a large verdict card with Senado and TCU side by side, the workweek and the recommendation', function () {
        $contract = webAnalyzedContract($this->tenant);
        signIn();

        $this->get("/contratos/{$contract->id}")->assertOk()
            ->assertSee('class="verdict-reduzir_de_oficio', false)
            ->assertSee('data-testid="veredito-percentual">−3,52%', false)
            ->assertSee('data-testid="veredito-valor">−R$ 35.216,36', false)
            ->assertSeeInOrder(['data-testid="cenario-principal"', 'Senado', '−3,5216%', 'data-testid="cenario-alternativo"', 'TCU', '−3,5904%'], false)
            ->assertSeeInOrder(['data-testid="bloco-jornada"', 'A partir de 16/12/2026', '+R$ 37.250,38'], false)
            ->assertSee('Recomendação e rito')
            ->assertSee('Documentos a pedir à contratada')
            ->assertSee('Baixar relatório PDF')
            ->assertSee('Refazer análise');
    });

    it('highlights the result right after the analysis', function () {
        $contract = webAnalyzedContract($this->tenant);
        signIn();

        $this->followingRedirects()->post("/contratos/{$contract->id}/analises")
            ->assertOk()->assertSee('Análise concluída agora');
    });
});

describe('Livewire lists', function () {
    it('shows a coloured verdict badge in the contract list and filters by verdict and search', function () {
        webAnalyzedContract($this->tenant, '015/2024');
        app(TenantContext::class)->runAs($this->tenant, fn () => tap(new Contract, fn ($c) => $c->forceFill(['status' => ContractStatus::Draft])->save()));
        signIn();
        app(TenantContext::class)->set($this->tenant->id);

        Livewire::test(ContractsTable::class)
            ->assertSee('data-verdict="reduzir_de_oficio"', false)
            ->assertSee('015/2024')->assertSee('a conferir')
            ->set('verdict', 'sem_efeito')->assertDontSee('015/2024')->assertSee('Nenhum contrato encontrado')
            ->set('verdict', 'reduzir_de_oficio')->assertSee('015/2024')
            ->call('clear')->set('q', 'limpeza')->assertSee('015/2024')
            ->set('status', 'rascunho')->assertDontSee('015/2024');

        $this->get('/contratos?veredito=reduzir_de_oficio')->assertOk()->assertSee('015/2024');
    });

    it('polls the document list only while an extraction is running', function () {
        signIn();
        app(TenantContext::class)->set($this->tenant->id);
        $document = redesignDocument(ExtractionStatus::Processing);

        Livewire::test(DocumentsTable::class)->assertSee('wire:poll.10s', false)->assertSee('Há documentos em andamento');

        $document->update(['extraction_status' => ExtractionStatus::Completed]);
        Livewire::test(DocumentsTable::class)->assertDontSee('wire:poll.10s', false);
    });

    it('watches the extraction on the review and reloads when it ends', function () {
        signIn();
        app(TenantContext::class)->set($this->tenant->id);
        $document = redesignDocument(ExtractionStatus::Processing);
        $contract = Contract::query()->findOrFail($document->contract_id);

        Livewire::test(ExtractionWatcher::class, ['contractId' => $contract->id])->assertSee('Extração em andamento')->assertSee('1 documento');

        $document->update(['extraction_status' => ExtractionStatus::Completed]);
        $effects = Livewire::test(ExtractionWatcher::class, ['contractId' => $contract->id])->effects;
        expect($effects['xjs'] ?? [])->not->toBe([]);
    });
});

describe('upload limits', function () {
    it('turns an upload above the server limit into a friendly message (web and API)', function () {
        signIn();
        $tooBig = (string) (UploadLimits::perRequestBytes() + 1);

        $this->call('POST', '/documentos', [], [], [], ['CONTENT_LENGTH' => $tooBig, 'CONTENT_TYPE' => 'multipart/form-data; boundary=x'])
            ->assertRedirect('/documentos/enviar?erro=tamanho');
        $this->get('/documentos/enviar?erro=tamanho')->assertOk()
            ->assertSee('data-testid="envio-grande"', false)
            ->assertSee('Arquivo grande demais.')
            ->assertSee('Envie menos arquivos de cada vez');

        $this->call('POST', '/api/contract-documents', [], [], [], ['CONTENT_LENGTH' => $tooBig, 'HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(413)
            ->assertJsonPath('message', UploadLimits::tooLargeMessage());
    });

    it('reads the PHP size notation', function () {
        expect(UploadLimits::iniBytes('8M'))->toBe(8 * 1024 * 1024)
            ->and(UploadLimits::iniBytes('512K'))->toBe(512 * 1024)
            ->and(UploadLimits::iniBytes('1G'))->toBe(1024 ** 3)
            ->and(UploadLimits::iniBytes('0'))->toBe(0)
            ->and(UploadLimits::human(20 * 1024 * 1024))->toBe('20 MB');
    });
});
