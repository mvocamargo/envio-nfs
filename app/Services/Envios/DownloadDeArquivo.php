<?php

namespace App\Services\Envios;

use App\Facades\Audit;
use App\Http\Controllers\Fornecedor\EnvioController;
use App\Models\SubmissionFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Download de PDF pelo painel (A8): URL assinada de poucos minutos, como
 * anexo, e um registro de auditoria a cada link gerado.
 */
class DownloadDeArquivo
{
    public function url(SubmissionFile $arquivo, Model $ator): string
    {
        $minutos = (int) config('faturamento.armazenamento.minutos_url_download');

        $opcoes = [
            'ResponseContentType' => 'application/pdf',
            'ResponseContentDisposition' => EnvioController::dispositionAnexo($arquivo->original_name),
        ];
        if ($arquivo->s3_version_id !== null) {
            $opcoes['VersionId'] = $arquivo->s3_version_id;
        }

        $url = Storage::disk($arquivo->disk)->temporaryUrl($arquivo->path, now()->addMinutes($minutos), $opcoes);

        $envio = $arquivo->submission()->withTrashed()->first();

        Audit::log('submission.file_downloaded', $arquivo, [
            'protocol' => $envio?->protocol,
            'submission_id' => $arquivo->submission_id,
            'arquivo' => $arquivo->original_name,
            'via' => 'painel',
        ], $ator);

        return $url;
    }
}
