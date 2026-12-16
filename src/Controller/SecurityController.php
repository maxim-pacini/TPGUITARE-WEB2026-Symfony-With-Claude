<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Exception\EmailAlreadyUsedException;
use App\Exception\TooManyRegistrationsException;
use App\Form\RegistrationFormType;
use App\Service\Security\UserRegistration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_catalog_index');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par le pare-feu (clé « logout »).');
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, UserRegistration $registration, Security $security): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_catalog_index');
        }

        $form = $this->createForm(RegistrationFormType::class, new RegistrationData());

        // Limitation des soumissions avant la validation (qui interroge la base et l'API de mots de passe compromis).
        if ($request->isMethod('POST')) {
            try {
                $registration->registerAttempt($request->getClientIp());
            } catch (TooManyRegistrationsException $e) {
                $form->addError(new FormError($e->getMessage()));

                return $this->render('security/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }
        }

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $registration->register($form->getData(), $request->getClientIp());
            } catch (EmailAlreadyUsedException $e) {
                $form->get('email')->addError(new FormError($e->getMessage()));
            } catch (TooManyRegistrationsException $e) {
                $form->addError(new FormError($e->getMessage()));

                return $this->render('security/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            if (isset($user)) {
                $security->login($user, 'form_login', 'main');
                $this->addFlash('success', \sprintf('Bienvenue %s, votre compte a bien été créé.', $user->getFirstName()));

                return new RedirectResponse($this->generateUrl('app_catalog_index'));
            }
        }

        return $this->render('security/register.html.twig', ['form' => $form]);
    }
}
