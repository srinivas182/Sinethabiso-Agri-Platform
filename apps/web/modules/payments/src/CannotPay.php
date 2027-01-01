<?php

namespace Modules\Payments;

use RuntimeException;

/** The service did not take the batch. Nothing of it was paid. */
class CannotPay extends RuntimeException {}
