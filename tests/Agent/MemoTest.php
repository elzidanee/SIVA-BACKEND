<?php

declare(strict_types=1);

namespace Tests\Agent;

use App\Agent\Llm\FakeClient;
use App\Agent\Memo\MemoComposer;
use App\Agent\Memo\MemoValidator;
use App\Agent\Memo\TemplateMemoWriter;
use App\Domain\Claims\ClaimAssessor;
use App\Enums\DecisionAction;
use App\Enums\LineCategory;
use App\Models\AgentRun;
use App\Models\Claim;
use App\Models\Finding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * MemoValidator and the LLM memo with template fallback (PRD 10.8).
 */
final class MemoTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    private Claim $claim;

    /** @var Collection<int, Finding> */
    private Collection $findings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->tariff('IT010', 'K2', '40000.00', '50000.00');

        // R04: IT010 at 150000 against max_ref 50000 (ratio 3.00, severity 4).
        $claim = $this->importClaim(lines: [
            $this->line('IT001', LineCategory::Kamar, 3, '300000', '2026-11-02 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 1, '150000'),
        ]);
        app(ClaimAssessor::class)->triage($claim);
        $this->claim = $claim->refresh();
        $this->findings = $this->claim->currentFindings()->get();
    }

    public function test_a_faithful_memo_passes(): void
    {
        $this->assertSame([], $this->validate($this->memo()));
    }

    public function test_the_template_memo_passes_its_own_validator(): void
    {
        $template = app(TemplateMemoWriter::class)->write($this->claim, $this->findings, DecisionAction::Release);

        $this->assertSame([], $this->validate($template));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function brokenMemos(): array
    {
        return [
            'invented amount' => ['Rp1.050.000', 'Rp1.200.000'],
            'invented ratio' => ['3,00×', '3,40×'],
            'unknown finding' => ['[F-%d]', '[F-999999]'],
            'other action' => ['**release**', '**reject**'],
            'forbidden word' => ['perlu ditinjau', 'indikasi fraud'],
            'missing section' => ['**Batasan**', '**Catatan**'],
            'invented date' => ['2026-11-02', '2026-10-01'],
        ];
    }

    #[DataProvider('brokenMemos')]
    public function test_a_memo_that_departs_from_the_evidence_is_refused(string $search, string $replace): void
    {
        $memo = $this->memo();
        $search = sprintf($search, $this->findings->first()->id);

        $this->assertStringContainsString($search, $memo);
        $this->assertNotSame([], $this->validate(str_replace($search, $replace, $memo)));
    }

    public function test_numbers_in_indonesian_and_english_formats_are_normalised(): void
    {
        $this->assertSame('12069200', MemoValidator::normalizeNumber('12.069.200,00'));
        $this->assertSame('12069200', MemoValidator::normalizeNumber('12,069,200.00'));
        $this->assertSame('1.35', MemoValidator::normalizeNumber('1,35'));
        $this->assertSame('1.6', MemoValidator::normalizeNumber('1.60'));
        $this->assertSame('0', MemoValidator::normalizeNumber('0.00'));
        $this->assertNull(MemoValidator::normalizeNumber('1.2.3'));
    }

    public function test_composer_keeps_a_valid_llm_memo(): void
    {
        $llm = (new FakeClient)->pushFor('draft_review_memo', ['body_md' => $this->memo()]);

        $memo = $this->composer($llm)->compose($this->claim, $this->findings, DecisionAction::Release, $this->agentRun());

        $this->assertSame('llm', $memo['source']);
        $this->assertSame($this->memo(), $memo['body_md']);
    }

    public function test_composer_retries_once_then_uses_the_template(): void
    {
        $bad = ['body_md' => str_replace('Rp1.050.000', 'Rp9.999.999', $this->memo())];
        $llm = (new FakeClient)->pushFor('draft_review_memo', $bad, $bad);

        $memo = $this->composer($llm)->compose($this->claim, $this->findings, DecisionAction::Release, $this->agentRun());

        $this->assertSame('template', $memo['source']);
        $this->assertStringContainsString(TemplateMemoWriter::TEMPLATE_MARKER, $memo['body_md']);
        $this->assertCount(2, $llm->calls());
        $this->assertStringContainsString('angka 9.999.999', $llm->calls()[1]['messages'][3]['content']);
    }

    private function memo(): string
    {
        $finding = $this->findings->first();

        return implode("\n", [
            '**Ringkasan**',
            "Klaim {$this->claim->claim_no} bernilai Rp1.050.000 dengan skor {$this->claim->score} pada lane B, dirawat 2026-11-02 sampai 2026-11-05.",
            '',
            '**Temuan**',
            "- Harga obat IT010 sebesar Rp150.000 melebihi tarif maksimum Rp50.000 (rasio 3,00×), perlu ditinjau. [F-{$finding->id}]",
            '',
            '**Usulan**',
            'Usulan sistem: **release**. Keputusan akhir tetap pada verifikator.',
            '',
            '**Batasan**',
            'Aturan dan tarif adalah simulasi; memo ini bukan penilaian medis.',
        ]);
    }

    /**
     * @return list<string>
     */
    private function validate(string $memo): array
    {
        return app(MemoValidator::class)->validate($memo, $this->claim, $this->findings, DecisionAction::Release);
    }

    private function composer(FakeClient $llm): MemoComposer
    {
        return new MemoComposer($llm, app(MemoValidator::class), app(TemplateMemoWriter::class));
    }

    private function agentRun(): AgentRun
    {
        return AgentRun::query()->create([
            'claim_id' => $this->claim->id,
            'status' => 'running',
            'step_count' => 0,
            'clarification_cycles' => 0,
            'max_steps' => 12,
            'llm_mode' => 'fake',
        ]);
    }
}
