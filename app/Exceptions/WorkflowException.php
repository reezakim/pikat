<?php

namespace App\Exceptions;

use DomainException;

/** Penolakan aturan bisnis. Pesannya ditulis untuk dibaca pengguna. */
class WorkflowException extends DomainException {}
