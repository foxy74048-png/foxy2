<?php

namespace App\Commerce\Fiscal;

use RuntimeException;

/** Falha ao falar com o provedor fiscal (fora do ar, token errado...). A mensagem vai para a tela. */
class FiscalError extends RuntimeException {}
