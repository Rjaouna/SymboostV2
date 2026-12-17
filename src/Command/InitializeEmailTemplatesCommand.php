<?php

namespace App\Command;

use App\Email\{EmailCatalog, EmailContent};
use App\Entity\EmailTemplate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:email-templates:init', description: 'Initialise les modèles sans écraser les personnalisations')]
final class InitializeEmailTemplatesCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, private EmailContent $content) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = 0;
        foreach (array_keys(EmailCatalog::all()) as $key) {
            if ($this->em->find(EmailTemplate::class, $key)) continue;
            $this->em->persist(new EmailTemplate($key, $this->content->original($key)));
            ++$count;
        }
        $this->em->flush();
        $output->writeln("$count modèle(s) initialisé(s).");
        return Command::SUCCESS;
    }
}
