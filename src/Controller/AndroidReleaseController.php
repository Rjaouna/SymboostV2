<?php

namespace App\Controller;

use App\Service\AndroidRelease;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{BinaryFileResponse, Request, Response, ResponseHeaderBag};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AndroidReleaseController extends AbstractController
{
    #[Route('/admin/android-release/qr', name: 'android_release_qr', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function qr(AndroidRelease $releases, Request $request): Response
    {
        $release = $releases->current();
        if (!$release) throw $this->createNotFoundException('Aucune APK publiée.');
        $token = $releases->mobileToken($release['sha256'], time());
        if ($request->query->getBoolean('metadata')) {
            $response = $this->json(['imageUrl' => $this->generateUrl('android_release_qr_image', ['token' => $token])]);
            $response->headers->set('Cache-Control', 'private, no-store');
            return $response;
        }
        return $this->qrImage($token, $releases);
    }

    #[Route('/admin/android-release/qr-image/{token}', name: 'android_release_qr_image', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function qrImage(string $token, AndroidRelease $releases): Response
    {
        $release = $releases->current();
        $digest = $releases->validToken($token, time());
        if (!$release || !$digest || !hash_equals($release['sha256'], $digest)) {
            throw $this->createNotFoundException('Ce QR code a expiré.');
        }
        $url = $releases->mobileUrlForToken($token);
        $png = (new PngWriter())->write(new QrCode(data: $url, size: 320, margin: 16))->getString();
        return new Response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    #[Route('/admin/android-release/download', name: 'android_release_download', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function download(AndroidRelease $releases): Response
    {
        $release = $releases->current();
        if (!$release) throw $this->createNotFoundException('Aucune APK publiée.');
        return $this->fileResponse($release);
    }

    #[Route('/android-release/mobile/{token}', name: 'android_release_mobile', methods: ['GET'])]
    public function mobile(string $token, AndroidRelease $releases): Response
    {
        $digest = $releases->validToken($token, time());
        $release = $releases->current();
        if (!$digest || !$release || !hash_equals($release['sha256'], $digest)) {
            throw $this->createNotFoundException('Ce lien a expiré. Demandez un nouveau QR code à votre administrateur.');
        }
        return $this->fileResponse($release);
    }

    private function fileResponse(array $release): BinaryFileResponse
    {
        $response = $this->file($release['file'], 'SYMBOOST.apk', ResponseHeaderBag::DISPOSITION_ATTACHMENT);
        $response->headers->set('Content-Type', 'application/vnd.android.package-archive');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        return $response;
    }
}
