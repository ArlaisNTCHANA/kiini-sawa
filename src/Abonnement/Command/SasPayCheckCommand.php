<?php

namespace App\Abonnement\Command;

use App\Abonnement\Service\SasPay\SasPayClient;
use App\Abonnement\Service\SasPay\SasPayException;
use App\Abonnement\Service\SasPay\SasPayPayments;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Paiements en ligne SasPay (10/12/2026) : vérifie auprès de SasPay les paiements encore ouverts, au cas où un avis de
 * paiement se serait perdu. Lancée chaque jour par bin/ops/cron-rappels.sh ; sans clé SasPay, elle ne fait rien.
 * Avec --connexion : vérifie seulement que la clé est acceptée (bin/ops/configurer-saspay.sh).
 */
#[AsCommand(name: 'app:saspay:verifier', description: 'Vérifie les paiements en ligne SasPay encore ouverts')]
class SasPayCheckCommand extends Command
{
    public function __construct(private readonly SasPayClient $client, private readonly SasPayPayments $payments)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('connexion', null, InputOption::VALUE_NONE, 'Vérifier seulement que la clé SasPay est acceptée');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->client->isConfigured()) {
            $output->writeln('SasPay n\'est pas configuré (clé ou secret de signature absent) : rien à faire.');

            return $input->getOption('connexion') ? Command::FAILURE : Command::SUCCESS;
        }
        $mode = $this->client->isSandbox() ? 'mode essai' : 'mode réel';
        if ($input->getOption('connexion')) {
            try {
                $this->client->ping();
            } catch (SasPayException $e) {
                $output->writeln(sprintf('SasPay (%s) : %s', $mode, $e->getMessage()));

                return Command::FAILURE;
            }
            $output->writeln(sprintf('SasPay (%s) : la clé est acceptée.', $mode));

            return Command::SUCCESS;
        }
        $n = $this->payments->syncOpen();
        $output->writeln(sprintf('SasPay (%s) : %d payé(s), %d non abouti(s), %d en attente, %d erreur(s).', $mode, $n['paid'], $n['failed'], $n['pending'], $n['errors']));

        return Command::SUCCESS;
    }
}
