<?php

namespace Modules\Partners;

use App\Platform\Field\SaysNo;
use RuntimeException;

class Wrong extends RuntimeException implements SaysNo {}
