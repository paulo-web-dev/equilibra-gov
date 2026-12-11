<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\NormativeStatus;
use App\Enums\TaxScenario;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TaxParameterRequest;
use App\Models\ParameterRevision;
use App\Models\TaxParameter;
use App\Services\Admin\AffectedAnalyses;
use App\Services\Admin\ParameterEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** parametros_tributarios: global, edited only by the admin profile, every change recorded. */
class TaxParameterController extends Controller
{
    public function index(): View
    {
        return view('web.admin.tax.index', [
            'parameters' => TaxParameter::query()->orderBy('valid_from')->orderBy('scenario')->get(),
            'revisions' => ParameterRevision::query()->with('user')->where('parameter_table', 'parametros_tributarios')->latest('id')->limit(30)->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new TaxParameter(['iss_icms_factor' => '100.0000', 'normative_status' => NormativeStatus::Estimate]));
    }

    public function store(TaxParameterRequest $request, ParameterEditor $editor): RedirectResponse
    {
        return $this->save(new TaxParameter, $request, $editor, 'Parâmetro criado.');
    }

    public function edit(TaxParameter $taxParameter): View
    {
        return $this->form($taxParameter);
    }

    public function update(TaxParameterRequest $request, TaxParameter $taxParameter, ParameterEditor $editor): RedirectResponse
    {
        return $this->save($taxParameter, $request, $editor, 'Parâmetro alterado. Análises já feitas não mudam: use "Refazer análises afetadas" abaixo.');
    }

    private function save(TaxParameter $parameter, TaxParameterRequest $request, ParameterEditor $editor, string $message): RedirectResponse
    {
        try {
            $parameter = $editor->saveTax($parameter, $request->parameterData(), $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors(['parameter' => $e->getMessage()]);
        }

        return redirect()->route('admin.tax.edit', $parameter)->with('status', $message);
    }

    public function rerun(TaxParameter $taxParameter, AffectedAnalyses $affected): RedirectResponse
    {
        $result = $affected->rerun($affected->forTax($taxParameter), request()->user());
        $message = match (true) {
            $result['rerun'] === 0 && $result['failed'] === 0 => 'Nenhuma análise a refazer.',
            default => "Análises refeitas: {$result['rerun']} contrato(s).".($result['failed'] > 0 ? " Falharam: {$result['failed']} (detalhes no log)." : ''),
        };

        return redirect()->route('admin.tax.edit', $taxParameter)->with($result['failed'] > 0 ? 'error' : 'status', $message);
    }

    private function form(TaxParameter $parameter): View
    {
        return view('web.admin.tax.form', [
            'parameter' => $parameter,
            'affected' => $parameter->exists ? app(AffectedAnalyses::class)->forTax($parameter) : collect(),
            'scenarios' => TaxScenario::cases(),
            'statuses' => NormativeStatus::cases(),
            'revisions' => $parameter->exists
                ? ParameterRevision::query()->with('user')->where('parameter_table', 'parametros_tributarios')->where('parameter_id', $parameter->id)->latest('id')->get()
                : collect(),
        ]);
    }
}
