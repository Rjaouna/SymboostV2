<?php
// src/Controller/MailerController.php
namespace App\Controller;

use Symfony\Component\Mime\Email;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class MailerController extends AbstractController
{
	#[Route('/email', name: 'send_email', methods: ['POST'])]
	public function sendEmail(Request $request, MailerInterface $mailer, LoggerInterface $logger): Response
	{
		if (!$this->isCsrfTokenValid('test_email', $request->headers->get('X-CSRF-TOKEN') ?? $request->request->getString('_token'))) {
			throw $this->createAccessDeniedException('La confirmation a expiré.');
		}
		// Création de l'e-mail
		$email = (new Email())
		->from('service@sym-boost.com')
		->to($this->getUser()->getUserIdentifier())
		->subject('Test Email')
		->html('<p>This is a test email!</p>');
		// Tentative d'envoi avec gestion des erreurs
		try {
			$mailer->send($email);
			return new Response('E-mail envoyé avec succès !', Response::HTTP_OK);
		} catch (TransportExceptionInterface $e) {
			$logger->error('Échec de l’envoi du message de test.', ['exception' => $e]);
			return new Response('Le message de test n’a pas pu être envoyé. Consultez les journaux du serveur.', Response::HTTP_INTERNAL_SERVER_ERROR);
		}

	}
}
