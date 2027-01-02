<?php

namespace Modules\Privacy;

use App\Models\User;
use App\Platform\People\Access;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Farmers\Farmer;

/** An officer at the farm writes down what the farmer wants. */
class PhoneRights
{
    public function __construct(private readonly Rights $rights, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function ask(User $me, array $data): array
    {
        $check = Validator::make($data, ['id' => 'required|uuid', 'farmer' => 'required|uuid', 'kind' => ['required', Rule::in(Ask::KINDS)], 'words' => 'nullable|string|max:500']);
        $farmer = $check->fails() ? null : Farmer::with('area')->find($data['farmer']);
        if ($farmer?->merged_into !== null) {
            $farmer = Farmer::with('area')->find($farmer->merged_into);
        }
        if ($farmer === null || $farmer->left_at !== null || ! $this->access->may($me, 'farmers.write', $farmer->area)) {
            return ['status' => 'refused', 'message' => 'This farmer is not in your ward any more.'];
        }
        try {
            $this->rights->ask($me, $farmer, $data['kind'], $data['words'] ?? null, 'app', $data['id']);
        } catch (Wrong $wrong) {
            return ['status' => 'refused', 'message' => $wrong->getMessage()];
        }

        return ['status' => 'done'];
    }
}
