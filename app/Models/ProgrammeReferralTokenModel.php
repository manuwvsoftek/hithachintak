<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Backs the generic, per-(user, programme) public self-registration link
 * (/rp/<token> — see PublicReferralController::showProgrammeForm()/
 * storeProgramme()). Deliberately separate from UserModel's own single
 * referral_token column, which is permanently Hithachintak-only and keeps
 * working unchanged for every link already shared under /r/<token>.
 */
class ProgrammeReferralTokenModel extends Model
{
    protected $table         = 'programme_referral_tokens';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = '';
    protected $allowedFields = ['user_id', 'programme_id', 'token'];

    /** @return array{id:int,user_id:int,programme_id:int,token:string,created_at:string}|null */
    public function findByToken(string $token): ?array
    {
        return $this->where('token', $token)->first();
    }

    /**
     * Generates (once) and returns this user's own personal registration-
     * link token for this specific programme — same random-token pattern
     * as UserModel::ensureReferralToken()/Enrolment::generatePublicToken(),
     * application-level uniqueness check since there's no DB-level unique
     * constraint enforcing randomness itself (only that the final value is
     * unique). Idempotent: an existing token for this user+programme is
     * returned unchanged, so a link already shared keeps working.
     */
    public function ensureToken(int $userId, int $programmeId): string
    {
        $existing = $this->where('user_id', $userId)->where('programme_id', $programmeId)->first();
        if ($existing) {
            return $existing['token'];
        }

        do {
            $token = strtolower(bin2hex(random_bytes(5)));
        } while ($this->where('token', $token)->first());

        $this->insert(['user_id' => $userId, 'programme_id' => $programmeId, 'token' => $token]);

        return $token;
    }
}
