<?php

namespace App\Services\SupplierMail;

use RuntimeException;

/** The system could not get an access token for Microsoft 365 (see Microsoft365::accessToken()). */
class Microsoft365SignInFailed extends RuntimeException {}
