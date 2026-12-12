<?php

namespace App\Controller\InterfacesUsers;

use App\Entity\{ShippingAddress, User};
use App\Form\ShippingAddressType;
use App\Service\ShippingAddressBook;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Form\FormError;

#[IsGranted('ROLE_USER')]
#[Route('/client/adresses-livraison')]
final class ShippingAddressController extends AbstractController
{
    #[Route('', name: 'shipping_address_index', methods: ['GET'])]
    public function index(Request $request, ShippingAddressBook $book): Response
    {
        return $this->render('shipping_address/index.html.twig', ['addresses' => $book->all($this->owner()), 'return_to' => $this->returnTo($request)]);
    }

    #[Route('/nouvelle', name: 'shipping_address_new', methods: ['GET', 'POST'])]
    public function create(Request $request, ShippingAddressBook $book): Response
    {
        $address = new ShippingAddress($this->owner());
        $address->recipient = $this->owner()->getNomSociete() ?: $this->owner()->getNomResponsable() ?: '';
        $address->phone = $this->owner()->getTelephoneMobile();
        return $this->form($request, $book, $address);
    }

    #[Route('/{id}/modifier', name: 'shipping_address_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, ShippingAddressBook $book): Response
    {
        return $this->form($request, $book, $book->owned($this->owner(), $id) ?? throw $this->createNotFoundException());
    }

    #[Route('/{id}/supprimer', name: 'shipping_address_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request, ShippingAddressBook $book): Response
    {
        $address = $book->owned($this->owner(), $id) ?? throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('shipping_address_delete_'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException('La confirmation a expiré.');
        $book->archive($this->owner(), $address);
        $this->addFlash('success', 'L’adresse a été retirée de votre carnet. Les commandes existantes sont conservées.');
        return $this->redirectToRoute('shipping_address_index', array_filter(['returnTo' => $this->returnTo($request)]), Response::HTTP_SEE_OTHER);
    }

    private function form(Request $request, ShippingAddressBook $book, ShippingAddress $address): Response
    {
        $return = $this->returnTo($request);
        $parameters = $address->getId() !== null ? ['id' => $address->getId()] : [];
        if ($return !== null) $parameters['returnTo'] = $return;
        $form = $this->createForm(ShippingAddressType::class, $address, ['action' => $this->generateUrl($address->getId() !== null ? 'shipping_address_edit' : 'shipping_address_new', $parameters)]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $address->isDefault = true;
                $book->save($this->owner(), $address);
                $this->addFlash('success', 'Votre adresse de livraison a été enregistrée.');
                if ($return !== null) {
                    parse_str(parse_url($return, PHP_URL_QUERY) ?? '', $parameters);
                    $parameters['shippingAddress'] = (string) $address->getId();
                    return $this->redirect('/user/commande/new?'.http_build_query($parameters), Response::HTTP_SEE_OTHER);
                }
                return $this->redirectToRoute('shipping_address_index', [], Response::HTTP_SEE_OTHER);
            } catch (\DomainException $error) {
                $form->addError(new FormError($error->getMessage()));
            }
        }
        return $this->render('shipping_address/form.html.twig', ['form' => $form, 'address' => $address, 'return_to' => $return], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    private function owner(): User
    {
        $owner = $this->getUser();
        if (!$owner instanceof User || $owner->getType() !== 'Revendeur') throw $this->createAccessDeniedException();
        return $owner;
    }

    private function returnTo(Request $request): ?string
    {
        $return = $request->query->get('returnTo');
        if (!is_string($return) || strlen($return) > 5000 || !str_starts_with($return, '/user/commande/new') || str_starts_with($return, '//')) return null;
        $parts = parse_url($return);
        return is_array($parts) && !isset($parts['host']) && !isset($parts['scheme']) && ($parts['path'] ?? '') === '/user/commande/new' ? $return : null;
    }
}
