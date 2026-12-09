<?php

namespace App\Exceptions;

use RuntimeException;

/** Pesan galatnya ditampilkan ke admin, jadi jangan memuat rahasia atau data pribadi. */
class MessengerException extends RuntimeException {}
