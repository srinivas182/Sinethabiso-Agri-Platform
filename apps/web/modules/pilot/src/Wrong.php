<?php

namespace Modules\Pilot;

use App\Platform\Field\SaysNo;
use RuntimeException;

/** Something that cannot be done, in words for the person. */
class Wrong extends RuntimeException implements SaysNo {}
