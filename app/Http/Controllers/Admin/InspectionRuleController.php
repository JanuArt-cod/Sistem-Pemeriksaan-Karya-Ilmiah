<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Juknis\JuknisManagementService;
use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleSeverity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Juknis\InspectionRuleRequest;
use App\Models\InspectionRule;
use App\Models\JuknisVersion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use LogicException;

class InspectionRuleController extends Controller
{
    public function __construct(
        private readonly JuknisManagementService $juknisService,
    ) {}

    public function create(JuknisVersion $juknisVersion): View|RedirectResponse
    {
        if (! $juknisVersion->isEditable()) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', 'Aturan tidak dapat ditambahkan karena versi juknis sudah terkunci. Salin ke versi baru untuk membuat perubahan.');
        }

        $nextSortOrder = ((int) ($juknisVersion->rules()->max('sort_order') ?? 0)) + 10;

        $rule = new InspectionRule([
            'severity' => InspectionRuleSeverity::Medium,
            'is_enabled' => true,
            'sort_order' => $nextSortOrder,
        ]);

        return view('admin.juknis.rules.form', [
            'version' => $juknisVersion,
            'rule' => $rule,
            'isEdit' => false,
            'categories' => InspectionRuleCategory::cases(),
            'checkMethods' => InspectionRuleCheckMethod::cases(),
            'severities' => InspectionRuleSeverity::cases(),
        ]);
    }

    public function store(
        InspectionRuleRequest $request,
        JuknisVersion $juknisVersion
    ): RedirectResponse {
        $admin = $this->authenticatedAdmin($request);

        try {
            $rule = $this->juknisService->createRule(
                $juknisVersion,
                $request->validatedRuleData(),
                $admin
            );
        } catch (LogicException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.juknis.show', $juknisVersion)
            ->with('status', "Aturan {$rule->rule_code} berhasil ditambahkan ke versi {$juknisVersion->version_number}.");
    }

    public function edit(JuknisVersion $juknisVersion, InspectionRule $rule): View|RedirectResponse
    {
        $this->assertRuleBelongsToVersion($juknisVersion, $rule);

        if (! $juknisVersion->isEditable()) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', 'Aturan tidak dapat diedit karena versi juknis sudah terkunci.');
        }

        return view('admin.juknis.rules.form', [
            'version' => $juknisVersion,
            'rule' => $rule,
            'isEdit' => true,
            'categories' => InspectionRuleCategory::cases(),
            'checkMethods' => InspectionRuleCheckMethod::cases(),
            'severities' => InspectionRuleSeverity::cases(),
        ]);
    }

    public function update(
        InspectionRuleRequest $request,
        JuknisVersion $juknisVersion,
        InspectionRule $rule
    ): RedirectResponse {
        $this->assertRuleBelongsToVersion($juknisVersion, $rule);
        $admin = $this->authenticatedAdmin($request);

        try {
            $updated = $this->juknisService->updateRule(
                $rule,
                $request->validatedRuleData(),
                $admin
            );
        } catch (LogicException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.juknis.show', $juknisVersion)
            ->with('status', "Aturan {$updated->rule_code} berhasil diperbarui.");
    }

    public function destroy(
        Request $request,
        JuknisVersion $juknisVersion,
        InspectionRule $rule
    ): RedirectResponse {
        $this->assertRuleBelongsToVersion($juknisVersion, $rule);
        $admin = $this->authenticatedAdmin($request);
        $ruleCode = $rule->rule_code;

        try {
            $this->juknisService->deleteRule($rule, $admin);
        } catch (LogicException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.juknis.show', $juknisVersion)
            ->with('status', "Aturan {$ruleCode} berhasil dihapus.");
    }

    private function assertRuleBelongsToVersion(JuknisVersion $version, InspectionRule $rule): void
    {
        abort_unless((int) $rule->juknis_version_id === (int) $version->getKey(), 404);
    }

    private function authenticatedAdmin(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}