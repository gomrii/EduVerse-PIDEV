<?php

namespace App\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Security\Authenticator\OAuth2Authenticator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

class GoogleAuthenticator extends OAuth2Authenticator implements AuthenticationEntryPointInterface
{
    private $clientRegistry;
    private $entityManager;
    private $router;

    public function __construct(ClientRegistry $clientRegistry, EntityManagerInterface $entityManager, RouterInterface $router)
    {
        $this->clientRegistry = $clientRegistry;
        $this->entityManager = $entityManager;
        $this->router = $router;
    }

    public function supports(Request $request): ?bool
    {
        return $request->attributes->get('_route') === 'connect_google_check';
    }

    public function authenticate(Request $request): Passport
    {
        $client = $this->clientRegistry->getClient('google');
        $accessToken = $this->fetchAccessToken($client);

        return new SelfValidatingPassport(
            new UserBadge($accessToken->getToken(), function() use ($accessToken, $client, $request) {
                /** @var \League\OAuth2\Client\Provider\GoogleUser $googleUser */
                $googleUser = $client->fetchUserFromToken($accessToken);

                $emailName = $googleUser->getEmail();
                $googleId = $googleUser->getId();

                // 1) Is this a signup flow or a login flow?
                $session = $request->getSession();
                $chosenRole = $session->get('oauth_role') ?: $request->cookies->get('oauth_role');

                // 2) Find existing user
                $user = $this->entityManager->getRepository(User::class)->findOneBy(['googleId' => $googleId]);
                if (!$user) {
                    $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $emailName]);
                }

                // 3) If it's a signup (role chosen) but user already exists, block it!
                if ($chosenRole && $user) {
                    throw new \Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException(
                        'Cet email est déjà utilisé. Veuillez utiliser le bouton de connexion Google classique.'
                    );
                }

                // 4) If no user found and NO role chosen (direct login)
                if (!$user && !$chosenRole) {
                     throw new \Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException(
                        'MISSING_ACCOUNT' // Unique key for redirection logic
                    );
                }

                // 5) Create or Link
                if (!$user) {
                    $user = new User();
                    $user->setEmail($emailName);
                    $user->setFullName($googleUser->getName());
                    $user->setGoogleId($googleId);
                    $user->setCreatedAt(new \DateTimeImmutable());
                    $user->setIsApproved(false);
                } else {
                    // Link google ID if not already set (case where user signed up via email before)
                    if (!$user->getGoogleId()) {
                        $user->setGoogleId($googleId);
                    }
                }

                if ($chosenRole) {
                    $roleLabel = ucfirst(strtolower($chosenRole)); // 'Instructor' or 'Student'
                    $roleConst = 'ROLE_' . strtoupper($chosenRole); 
                    
                    // Force update role and roles
                    $user->setRole($roleLabel);
                    $user->setRoles([$roleConst]);
                    
                    // Reset statuses for administrative review
                    $user->setIsApproved(false);
                    $user->setIsRejected(false);
                    $user->setIsBlocked(false);
                    
                    // Cleanup session and cookie (cookie will expire anyway but good practice)
                    $session->remove('oauth_role');
                } elseif (!$user->getRole()) {
                    // Critical fallback if no role exists yet (default to Student)
                    $user->setRole('Student');
                    $user->setRoles(['ROLE_STUDENT']);
                    $user->setIsApproved(false);
                }

                $this->entityManager->persist($user);
                $this->entityManager->flush();

                return $user;
            })
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        /** @var \App\Entity\User $user */
        $user = $token->getUser();

        if (in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $response = new RedirectResponse($this->router->generate('admin_dashboard'));
            $response->headers->clearCookie('oauth_role');
            return $response;
        }

        if (in_array('ROLE_INSTRUCTOR', $user->getRoles(), true)) {
            $response = new RedirectResponse($this->router->generate('instructor_dashboard'));
            $response->headers->clearCookie('oauth_role');
            return $response;
        }

        if (in_array('ROLE_STUDENT', $user->getRoles(), true)) {
            $response = new RedirectResponse($this->router->generate('student_dashboard'));
            $response->headers->clearCookie('oauth_role');
            return $response;
        }

        $response = new RedirectResponse($this->router->generate('app_home'));
        $response->headers->clearCookie('oauth_role');
        return $response;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $message = strtr($exception->getMessageKey(), $exception->getMessageData());

        if ($message === 'MISSING_ACCOUNT') {
            $request->getSession()->getFlashBag()->add('danger', 'Aucun compte trouvé pour cet email. Veuillez d\'abord vous inscrire.');
            $response = new RedirectResponse($this->router->generate('app_register'));
            $response->headers->clearCookie('oauth_role');
            return $response;
        }

        $request->getSession()->getFlashBag()->add('danger', $message);

        $response = new RedirectResponse($this->router->generate('app_login'));
        $response->headers->clearCookie('oauth_role');
        return $response;
    }

   /**
     * Called when authentication is needed, but it's not sent.
     * This redirects to the "login".
     */
    public function start(Request $request, AuthenticationException $authException = null): Response
    {
        return new RedirectResponse(
            '/login', // might be the site, where users choose their oauth provider
            Response::HTTP_TEMPORARY_REDIRECT
        );
    }
}
