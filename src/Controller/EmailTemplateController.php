<?php

namespace App\Controller;

use App\Email\{EmailCatalog, EmailContent, ManagedMailer};
use App\Entity\{EmailTemplate, EmailDeliveryLog};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Psr\Cache\CacheItemPoolInterface;

#[Route('/admin/gestion-email')]
#[IsGranted('ROLE_ADMIN')]
final class EmailTemplateController extends AbstractController
{
    public function __construct(private CacheItemPoolInterface $emailTestCache) {}

    #[Route('', name: 'admin_email_templates', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $em, EmailContent $content): Response
    {
        $catalog = EmailCatalog::all();
        $key = $request->query->get('modele', array_key_first($catalog));
        if (!is_string($key) || !isset($catalog[$key])) throw $this->createNotFoundException();
        $row = $em->find(EmailTemplate::class, $key);
        $history = $request->query->getBoolean('historique');
        return $this->render('admin/email/index.html.twig', [
            'catalog' => $catalog, 'key' => $key, 'definition' => $catalog[$key],
            'row' => $row, 'content' => $row?->draft ?? $row?->published ?? $content->original($key),
            'examples' => $content->examples($key), 'history' => $history,
            'logs' => $history ? $em->getRepository(EmailDeliveryLog::class)->findBy([], ['id' => 'DESC'], 100) : [],
        ]);
    }

    #[Route('/{key}', name: 'admin_email_template_save', methods: ['POST'])]
    public function save(string $key, Request $request, EntityManagerInterface $em, EmailContent $content, ManagedMailer $mailer): Response
    {
        if (!isset(EmailCatalog::all()[$key])) throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('email-'.$key, $request->request->getString('_token'))) throw $this->createAccessDeniedException();
        $action = $request->request->getString('action');
        $row = $em->find(EmailTemplate::class, $key) ?? new EmailTemplate($key, $content->original($key));
        try {
            $data = in_array($action, ['restore', 'version'], true)
                ? $row->original : $content->validate($key, $request->request->all());
            if ($action === 'test') {
                $address = $request->request->getString('recipient');
                if (!filter_var($address, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $address)) throw new \InvalidArgumentException('Adresse de test invalide.');
                $limitKey = 'email_test_'.hash('sha256', $this->getUser()->getUserIdentifier());
                $item = $this->emailTestCache->getItem($limitKey);
                $attempts = array_filter($item->get() ?? [], static fn ($time) => $time > time() - 60);
                if (count($attempts) >= 5) throw new \InvalidArgumentException('Limite de cinq tests par minute atteinte.');
                $attempts[] = time(); $item->set($attempts)->expiresAfter(60); $this->emailTestCache->save($item);
                $rendered = $content->render($key, $data, $content->examples($key));
                $mailer->send($key, (new Email())->from('service@sym-boost.com')->to($address)
                    ->subject('[TEST] '.$rendered['subject'])->html($mailer->wrap($rendered['html'], $rendered['preview'], $rendered['logo'], $rendered['footer']))->text(strip_tags($rendered['html'])), [], true);
                $this->addFlash('success', 'E-mail de test envoyé à l’adresse indiquée.');
            } elseif (in_array($action, ['draft', 'publish', 'restore', 'version'], true)) {
                if ($action === 'restore') $data = $row->original;
                if ($action === 'version') {
                    $number = $request->request->getInt('version');
                    $found = array_values(array_filter($row->versions, static fn ($v) => $v['version'] === $number));
                    if (!$found) throw new \InvalidArgumentException('Version inconnue.');
                    $data = $found[0]['content'];
                }
                if ($action === 'restore') $row->restoreOriginal($this->getUser()->getUserIdentifier());
                else $row->save($data, $this->getUser()->getUserIdentifier(), $action === 'publish');
                $em->persist($row); $em->flush();
                $this->addFlash('success', match ($action) {'publish' => 'Modèle publié.', 'restore' => 'Modèle d’origine restauré.', 'version' => 'Version restaurée dans le brouillon.', default => 'Brouillon enregistré.'});
            } else throw new \InvalidArgumentException('Action inconnue.');
        } catch (\InvalidArgumentException $error) {
            $this->addFlash('danger', $error->getMessage());
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface) {
            $this->addFlash('danger', 'Le transport de messagerie a refusé le test.');
        }
        return $this->redirectToRoute('admin_email_templates', ['modele' => $key], Response::HTTP_SEE_OTHER);
    }
}
