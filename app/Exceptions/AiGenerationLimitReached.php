<?php

namespace App\Exceptions;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use RuntimeException;

final class AiGenerationLimitReached extends RuntimeException
{
    public function __construct(public readonly User $user)
    {
        parent::__construct('AI generation allowance used up for this account.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'AI cəhdləriniz bitib. Dizaynı redaktorda əl ilə dəyişə bilərsiniz.',
            'ai_generations' => $this->user->aiAllowance(),
        ], 429);
    }
}
