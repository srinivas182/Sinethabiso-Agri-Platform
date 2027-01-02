<?php

namespace Modules\PlatformHq;

use App\Platform\Field\SaysNo;
use RuntimeException;

class Wrong extends RuntimeException implements SaysNo {}
