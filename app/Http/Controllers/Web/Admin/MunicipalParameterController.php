<?php

namespace App\Http\Controllers\Web\Admin;

use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MunicipalParameterRequest;
use App\Models\MunicipalParameter;
use App\Models\ParameterRevision;
use App\Services\Admin\AffectedAnalyses;
use App\Services\Admin\ParameterEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** parametros_municipais (base do ISS por município): global, admin only, every change recorded. */
class MunicipalParameterController extends Controller
{
    public function index(): View
    {
        return view('web.admin.municipal.index', [
            'parameters' => MunicipalParameter::query()->orderBy('state')->orderBy('city')->get(),
            'revisions' => ParameterRevision::query()->with('user')->where('parameter_table', 'parametros_municipais')->latest('id')->limit(30)->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new MunicipalParameter);
    }

    public function store(MunicipalParameterRequest $request, ParameterEditor $editor): RedirectResponse
    {
        return $this->save(new MunicipalParameter, $request, $editor, 'Regra do município criada.');
    }

    public function edit(MunicipalParameter $municipalParameter): View
    {
        return $this->form($municipalParameter);
    }

    public function update(MunicipalParameterRequest $request, MunicipalParameter $municipalParameter, ParameterEditor $editor): RedirectResponse
    {
        return $this->save($municipalParameter, $request, $editor, 'Regra do município alterada. Análises já feitas não mudam: use "Refazer análises afetadas" abaixo.');
    }

    private function save(MunicipalParameter $parameter, MunicipalParameterRequest $request, ParameterEditor $editor, string $message): RedirectResponse
    {
        try {
            $parameter = $editor->saveMunicipal($parameter, $request->parameterData(), $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors(['parameter' => $e->getMessage()]);
        }

        return redirect()->route('admin.municipal.edit', $parameter)->with('status', $message);
    }

    public function rerun(MunicipalParameter $municipalParameter, AffectedAnalyses $affected): RedirectResponse
    {
        $result = $affected->rerun($affected->forMunicipal($municipalParameter), request()->user());
        $message = match (true) {
            $result['rerun'] === 0 && $result['failed'] === 0 => 'Nenhuma análise a refazer.',
            default => "Análises refeitas: {$result['rerun']} contrato(s).".($result['failed'] > 0 ? " Falharam: {$result['failed']} (detalhes no log)." : ''),
        };

        return redirect()->route('admin.municipal.edit', $municipalParameter)->with($result['failed'] > 0 ? 'error' : 'status', $message);
    }

    private function form(MunicipalParameter $parameter): View
    {
        return view('web.admin.municipal.form', [
            'parameter' => $parameter,
            'affected' => $parameter->exists ? app(AffectedAnalyses::class)->forMunicipal($parameter) : collect(),
            'revisions' => $parameter->exists
                ? ParameterRevision::query()->with('user')->where('parameter_table', 'parametros_municipais')->where('parameter_id', $parameter->id)->latest('id')->get()
                : collect(),
        ]);
    }
}
