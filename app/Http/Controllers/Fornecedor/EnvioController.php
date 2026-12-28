<?php

namespace App\Http\Controllers\Fornecedor;

use App\Facades\Audit;
use App\Http\Controllers\Controller;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * "Meus envios" (somente leitura), detalhe/sucesso e download dos PDFs.
 */
class EnvioController extends Controller
{
    public function index(Request $request): View
    {
        $envios = Submission::query()
            ->doUsuario($this->usuario($request))
            ->with('invoices')
            ->withCount('files')
            ->latest('id')
            ->paginate(20);

        return view('fornecedor.envios.index', ['envios' => $envios]);
    }

    public function create(): View
    {
        return view('fornecedor.envios.create');
    }

    public function show(Submission $submission): View
    {
        $submission->load('invoices.files');

        return view('fornecedor.envios.show', ['envio' => $submission]);
    }

    /**
     * Redireciona para uma URL assinada de poucos minutos, que baixa o PDF
     * como anexo (A8). A rota já passou pela policy.
     */
    public function download(Request $request, Submission $submission, SubmissionFile $file): RedirectResponse
    {
        $nome = Str::finish(Str::beforeLast($file->original_name, '.') ?: 'nota-fiscal', '.pdf');
        $minutos = (int) config('faturamento.armazenamento.minutos_url_download');

        $opcoes = [
            'ResponseContentType' => 'application/pdf',
            'ResponseContentDisposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $nome,
                Str::ascii($nome) === $nome ? $nome : 'nota-fiscal.pdf',
            ),
        ];
        if ($file->s3_version_id !== null) {
            $opcoes['VersionId'] = $file->s3_version_id;
        }

        $url = Storage::disk($file->disk)->temporaryUrl($file->path, now()->addMinutes($minutos), $opcoes);

        Audit::log('submission.file_downloaded', $file, [
            'protocol' => $submission->protocol,
            'submission_id' => $submission->id,
        ], $this->usuario($request));

        return redirect()->away($url);
    }

    private function usuario(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
