<?php

use App\Models\User;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

require_once __DIR__.'/market.php';

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

function owner(): User
{
    return User::factory()->owner()->create(['name' => 'Asha']);
}

/** A real file on disk, so that the server looks at what is inside and not at the name. */
function realFile(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'tshala');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

/** A person with one role. The area is the nation when it is not given. */
function person(string $role, ?Area $area = null, string $name = 'Naledi'): User
{
    $user = User::factory()->create(['name' => $name]);
    Assignment::create(['user_id' => $user->id, 'role' => $role, 'area_id' => ($area ?? Area::nation())->id]);

    return $user;
}

/** @return array{province: Area, region: Area, ward: Area, otherWard: Area, otherRegion: Area, farWard: Area} */
function places(): array
{
    $province = Area::nation()->addBelow('KwaZulu-Natal');
    $region = $province->addBelow('Region 7');
    $otherRegion = $province->addBelow('Region 8');

    return ['province' => $province, 'region' => $region, 'ward' => $region->addBelow('Ward 12'), 'otherWard' => $region->addBelow('Ward 31'),
        'otherRegion' => $otherRegion, 'farWard' => $otherRegion->addBelow('Ward 80')];
}
