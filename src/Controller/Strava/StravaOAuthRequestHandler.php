<?php

declare(strict_types=1);

namespace App\Controller\Strava;

use App\Domain\Import\ImportMode;
use App\Domain\Strava\InsufficientStravaAccessTokenScopes;
use App\Domain\Strava\InvalidStravaAccessToken;
use App\Domain\Strava\Strava;
use App\Domain\Strava\StravaClientId;
use App\Domain\Strava\StravaClientSecret;
use App\Infrastructure\Http\Response\HtmlResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Twig\Environment;

#[AsController]
final readonly class StravaOAuthRequestHandler
{
    public function __construct(
        private StravaClientId $stravaClientId,
        private StravaClientSecret $stravaClientSecret,
        private Strava $strava,
        private HttpClientInterface $httpClient,
        private ImportMode $importMode,
        private Environment $twig,
    ) {
    }

    #[Route(path: '/strava-oauth', name: 'strava_oauth', methods: ['GET'], priority: 2)]
    public function handle(Request $request): Response
    {
        if ($this->importMode->isFiles()) {
            return new HtmlResponse($this->twig->render('html/strava-oauth/not-available-in-file-import-mode.html.twig'));
        }

        try {
            $this->strava->verifyAccessToken();

            // Already authorized, load app.
            return new RedirectResponse('/', Response::HTTP_FOUND);
        } catch (\Exception $e) {
        }

        if ($e instanceof InsufficientStravaAccessTokenScopes) {
            // The user probably used the refresh token displayed on Strava's API settings page.
            // Even though the docs state explicitly that this will not work, users still do this and "report issues".
            return new HtmlResponse($this->twig->render('html/strava-oauth/insufficient-scopes.html.twig', [
                'stravaClientId' => $this->stravaClientId,
                'returnUrl' => $request->getSchemeAndHttpHost().'/strava-oauth',
            ]));
        }

        if ($e instanceof InvalidStravaAccessToken) {
            // The user has no valid access token yet, so we need to start the authorization process.
            if ($code = $request->query->get('code')) {
                try {
                    $refreshToken = $this->httpClient->request('POST', 'https://www.strava.com/oauth/token', [
                        'body' => [
                            'grant_type' => 'authorization_code',
                            'client_id' => (string) $this->stravaClientId,
                            'client_secret' => (string) $this->stravaClientSecret,
                            'code' => $code,
                        ],
                        'max_duration' => 30,
                    ])->toArray()['refresh_token'];

                    return new HtmlResponse($this->twig->render('html/strava-oauth/refresh-token.html.twig', [
                        'refreshToken' => $refreshToken,
                        'url' => $request->getSchemeAndHttpHost(),
                    ]));
                } catch (HttpExceptionInterface $e) {
                    $error = $e->getResponse()->getContent(false);
                } catch (ExceptionInterface $e) {
                    $error = $e->getMessage();
                }
            }

            return new HtmlResponse($this->twig->render('html/strava-oauth/start-authorization.html.twig', [
                'stravaClientId' => $this->stravaClientId,
                'returnUrl' => $request->getSchemeAndHttpHost().'/strava-oauth',
                'error' => $error ?? null,
            ]));
        }

        // Any other exception is unexpected.
        return new HtmlResponse($this->twig->render('html/strava-oauth/error-page.html.twig', [
            'error' => $e->getMessage(),
        ]));
    }
}
