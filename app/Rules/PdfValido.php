<?php

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * PDF de NF (A9): confere o conteúdo, não a extensão nem o tipo enviado pelo
 * navegador. Exige MIME real `application/pdf` (finfo), início `%PDF-` e
 * tamanho até FATURAMENTO_MAX_MB_POR_PDF.
 */
class PdfValido implements ValidationRule
{
    /** Bytes lidos do início do arquivo para identificar o tipo. */
    private const BYTES_INSPECIONADOS = 8192;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('Não foi possível receber um dos arquivos. Envie o PDF de novo.');

            return;
        }

        $nome = self::nome($value);
        $maxMb = (int) config('faturamento.max_mb_por_pdf');

        if ($value->getSize() > $maxMb * 1024 * 1024) {
            $fail("O arquivo \"{$nome}\" tem mais de {$maxMb} MB. Cada PDF pode ter no máximo {$maxMb} MB.");

            return;
        }

        $inicio = self::inicio($value);

        if ($inicio === null || $inicio === '') {
            $fail("O arquivo \"{$nome}\" está vazio ou não pôde ser lido.");

            return;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($inicio);

        if ($mime !== 'application/pdf' || ! str_starts_with($inicio, '%PDF-')) {
            $fail("O arquivo \"{$nome}\" não é um PDF válido. Envie a NF em PDF.");
        }
    }

    public static function nome(UploadedFile $arquivo): string
    {
        return mb_strimwidth($arquivo->getClientOriginalName(), 0, 80, '…');
    }

    /**
     * Primeiros bytes do arquivo, direto do disco temporário (local ou S3).
     */
    private static function inicio(UploadedFile $arquivo): ?string
    {
        try {
            $stream = $arquivo instanceof TemporaryUploadedFile
                ? $arquivo->readStream()
                : fopen($arquivo->getRealPath(), 'rb');

            if (! is_resource($stream)) {
                return null;
            }

            $bytes = stream_get_contents($stream, self::BYTES_INSPECIONADOS);
            fclose($stream);

            return $bytes === false ? null : $bytes;
        } catch (Throwable) {
            return null;
        }
    }
}
