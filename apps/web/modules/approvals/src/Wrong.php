<?php

namespace Modules\Approvals;

use App\Platform\Field\SaysNo;
use RuntimeException;

/** Something that cannot be, in words for the person who tried it. */
class Wrong extends RuntimeException implements SaysNo {}
