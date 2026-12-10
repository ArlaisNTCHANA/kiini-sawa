<?php

namespace App\Abonnement\Service\SasPay;

/** SasPay ne répond pas, refuse la demande ou répond de façon inattendue. Le message ne contient jamais de secret. */
final class SasPayException extends \RuntimeException
{
}
