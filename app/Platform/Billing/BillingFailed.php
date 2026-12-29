<?php

namespace App\Platform\Billing;

use RuntimeException;

/** O provedor de cobrança recusou ou não respondeu; nada mudou. */
class BillingFailed extends RuntimeException {}
