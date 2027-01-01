<?php

namespace Modules\Weighing;

use RuntimeException;

/** Something that may not happen at the scale, in words for a person. */
class Wrong extends RuntimeException {}
