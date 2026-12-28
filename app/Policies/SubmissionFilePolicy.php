<?php

namespace App\Policies;

use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Download de PDF (A8): só o dono do envio. Arquivo de outro fornecedor
 * responde 404 (IDOR).
 */
class SubmissionFilePolicy
{
    public function download(User $user, SubmissionFile $file): Response
    {
        $dono = Submission::query()->whereKey($file->submission_id)->value('user_id');

        return $dono !== null && (int) $dono === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
