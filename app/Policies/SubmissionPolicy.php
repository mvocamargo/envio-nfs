<?php

namespace App\Policies;

use App\Models\Submission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * O fornecedor só vê os próprios envios. Envio de outro fornecedor responde
 * 404, para não revelar que o envio existe (IDOR).
 */
class SubmissionPolicy
{
    public function view(User $user, Submission $submission): Response
    {
        return $submission->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
