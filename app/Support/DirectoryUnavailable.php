<?php

namespace App\Support;

use RuntimeException;

/** L'annuaire ne répond pas ou le compte de service est refusé : ce n'est pas la faute de l'utilisateur. */
class DirectoryUnavailable extends RuntimeException {}
