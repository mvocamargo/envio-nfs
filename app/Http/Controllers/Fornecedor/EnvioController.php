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
        $minutos = (int) config('faturamento.armazenamento.minutos_url_download');

        $opcoes = [
            'ResponseContentType' => 'application/pdf',
            'ResponseContentDisposition' => self::dispositionAnexo($file->original_name),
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

    /**
     * Monta o Content-Disposition de anexo. O `filename*` leva o nome original
     * em UTF-8; o `filename` de fallback é ASCII sanitizado, porque o Symfony
     * recusa (InvalidArgumentException) fallback com `%`, `/`, `\` ou fora de
     * `\x20-\x7e`, e recusa `/` e `\` até no nome UTF-8.
     */
    public static function dispositionAnexo(string $nomeOriginal): string
    {
        $base = Str::beforeLast(mb_scrub($nomeOriginal, 'UTF-8'), '.');
        $nome = str_replace(['/', '\\'], '_', Str::finish(trim($base) === '' ? 'nota-fiscal' : $base, '.pdf'));

        $fallback = (string) preg_replace('/[^\x20-\x7e]|[%\/\\\\]/u', '_', $nome);
        if (trim($fallback, " _.\t") === '' || trim($fallback, " _.\t") === 'pdf') {
            $fallback = 'nota-fiscal.pdf';
        }

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nome, $fallback);
    }

    private function usuario(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
