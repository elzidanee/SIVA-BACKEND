<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Domain\Rules\RuleEngine;
use App\Domain\Rules\RuleFinding;
use App\Enums\DocStatus;
use App\Enums\DocType;
use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\ClaimDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class IncompleteDocumentsRuleTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    public function test_import_creates_required_documents_from_the_lines(): void
    {
        $withExamination = $this->claimWithExamination(receive: false);
        $withoutExamination = $this->importClaim(receiveDocuments: false);

        $this->assertSame(['resume_medis', 'hasil_penunjang'], $this->types($withExamination));
        $this->assertSame(['resume_medis'], $this->types($withoutExamination));
    }

    public function test_missing_medical_resume_is_severity_three(): void
    {
        $finding = $this->r09($this->claimWithExamination(receive: false));

        $this->assertSame(3, $finding?->severity);
        $this->assertSame(['resume_medis', 'hasil_penunjang'], $finding->evidence['values']['missing_doc_types']);
    }

    public function test_missing_examination_results_only_is_severity_two(): void
    {
        $claim = $this->claimWithExamination(receive: false);
        ClaimDocument::query()->where('claim_id', $claim->id)->where('type', DocType::ResumeMedis)
            ->update(['status' => DocStatus::Received->value]);

        $this->assertSame(2, $this->r09($claim->refresh())?->severity);
    }

    public function test_no_finding_when_all_required_documents_are_received(): void
    {
        $this->assertNull($this->r09($this->claimWithExamination(receive: true)));
    }

    private function claimWithExamination(bool $receive): Claim
    {
        return $this->importClaim([], [
            ['item_code' => 'IT001', 'category' => LineCategory::Kamar, 'description' => 'Kamar', 'qty' => 1, 'unit_price' => '300000'],
            ['item_code' => 'IT045', 'category' => LineCategory::Penunjang, 'description' => 'Lab', 'qty' => 1, 'unit_price' => '150000'],
        ], $receive);
    }

    /**
     * @return list<string>
     */
    private function types(Claim $claim): array
    {
        return $claim->documents()->orderBy('id')->get()->map(fn (ClaimDocument $document): string => $document->type->value)->all();
    }

    private function r09(Claim $claim): ?RuleFinding
    {
        return app(RuleEngine::class)->runOnly($claim, ['R09'])[0]->finding ?? null;
    }
}
