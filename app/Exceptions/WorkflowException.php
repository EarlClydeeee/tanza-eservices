<?php

namespace App\Exceptions;

use DomainException;

/** A move the rules do not allow. The message is safe to show. */
class WorkflowException extends DomainException {}
