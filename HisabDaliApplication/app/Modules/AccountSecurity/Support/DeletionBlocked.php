<?php

namespace App\Modules\AccountSecurity\Support;

use RuntimeException;

/** The account cannot be deleted yet; the message is ready to show (AccountDeletion::whyNot). Added by hand (batch 18). */
final class DeletionBlocked extends RuntimeException {}
