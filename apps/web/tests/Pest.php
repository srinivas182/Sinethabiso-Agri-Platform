<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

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
