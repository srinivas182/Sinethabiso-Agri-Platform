<?php

namespace App\Platform\Field;

use RuntimeException;

/** Something that cannot be, for the parts that belong to no module. */
class Refused extends RuntimeException implements SaysNo {}
