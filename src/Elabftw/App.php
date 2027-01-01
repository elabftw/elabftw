<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Auth\Impersonation;
use Elabftw\Auth\ImpersonationGuard;
use Elabftw\Enums\Language;
use Elabftw\Enums\Messages;
use Elabftw\Enums\ThemeVariant;
use Elabftw\Exceptions\AppException;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\AuthenticatedUser;
use Elabftw\Models\Config;
use Elabftw\Models\ExperimentsCategories;
use Elabftw\Models\ExperimentsStatus;
use Elabftw\Models\ItemsStatus;
use Elabftw\Models\ResourcesCategories;
use Elabftw\Models\Notifications\UserNotifications;
use Elabftw\Models\Teams;
use Elabftw\Models\Users\Users;
use Elabftw\Services\Filter;
use Elabftw\Services\TeamsHelper;
use Elabftw\Traits\TwigTrait;
use Exception;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Twig\Error\RuntimeError;

use function basename;
use function bindtextdomain;
use function dirname;
use function in_array;
use function intdiv;
use function putenv;
use function setlocale;
use function textdomain;
use function array_merge;
use function array_key_exists;
use function array_key_first;
use function bind_textdomain_codeset;
use function sprintf;
use function time;

/**
 * This is a super class holding various global objects
 */
final class App
{
    use TwigTrait;

    /** @psalm-suppress PossiblyUnusedProperty this property is used in twig templates */
    public array $notifsArr = array();

    public array $experimentsCategoryArr = array();

    public array $itemsCategoryArr = array();

    // statuses of the current team, read once per request for the sidebar filters and the pages listing them
    public array $experimentsStatusArr = array();

    public array $itemsStatusArr = array();

    public Teams $Teams;

    private ?int $sessionExpiresAt = null;

    public function __construct(
        public Request $Request,
        public FlashBagAwareSessionInterface $Session,
        public Config $Config,
        public LoggerInterface $Log,
        public Users $Users,
        public bool $devMode = false,
        public bool $demoMode = false,
    ) {}

    public static function getDefaultLogger(): LoggerInterface
    {
        return new Logger('elabftw')->pushHandler(new ErrorLogHandler());
    }

    //-*-*-*-*-*-*-**-*-*-*-*-*-*-*-//
    //     _                 _      //
    //    | |__   ___   ___ | |_    //
    //    | '_ \ / _ \ / _ \| __|   //
    //    | |_) | (_) | (_) | |_    //
    //    |_.__/ \___/ \___/ \__|   //
    //                              //
    //-*-*-*-*-*-*-**-*-*-*-*-*-*-*-//
    public function boot(
        ?AnonymousUser $requestUser = null,
    ): void {
        $this->handleSessionExpiration();

        if ($this->Session->get('is_anon') === 1 && !$this->Config->configArr['anon_users']) {
            $this->Session->invalidate();
            throw new UnauthorizedException();
        }

        if ($requestUser !== null) {
            $this->loadUser($requestUser);
        } else {
            try {
                if (
                    $this->Session->has('is_auth')
                    && $this->Session->get('userid') !== 0
                ) {
                    $userid = (int) $this->Session->get('userid');
                    $team = (int) $this->Session->get('team');
                    if (!new TeamsHelper($team)->isActiveUserInTeam($userid)) {
                        throw new ForbiddenException();
                    }
                    $this->loadUser(new AuthenticatedUser($userid, $team));
                    $this->loadImpersonation();
                }
            } catch (ForbiddenException) {
                $this->Session->invalidate();
                throw new UnauthorizedException();
            }
            // outside of the try block above: a refused request must not kill the session
            if ($this->Users->impersonatorId !== null) {
                $Guard = new ImpersonationGuard();
                $Guard->assertAllowed($this->Request);
                // whatever happens next in this request, nothing can be written in the name of the impersonated user
                Db::getConnection()->setReadOnly(!$Guard->canWrite($this->Request));
            }

            if ($this->Session->get('is_anon') === 1) {
                // anon user only has access to a subset of pages
                $allowedPages = array(
                    'ApiController.php',
                    'database.php',
                    'download.php',
                    'experiments.php',
                    'index.php',
                    'logout.php',
                    'make.php',
                );
                if (!in_array(basename($this->Request->getScriptName()), $allowedPages, true)) {
                    throw new UnauthorizedException();
                }

                $this->loadUser(new AnonymousUser(
                    $this->Session->get('team'),
                    Language::tryFrom($this->getLang()) ?? Language::EnglishGB,
                ));
            }
        }

        $this->Teams = new Teams($this->Users, $this->Users->team);
        if ($this->Users->team) {
            $ExperimentsCategory = new ExperimentsCategories($this->Teams);
            $this->experimentsCategoryArr = $ExperimentsCategory->selectAll();
            $ResourcesCategory = new ResourcesCategories($this->Teams);
            $this->itemsCategoryArr = $ResourcesCategory->selectAll();
            $this->experimentsStatusArr = new ExperimentsStatus($this->Teams)->selectAll();
            $this->itemsStatusArr = new ItemsStatus($this->Teams)->selectAll();
        }
        $this->initi18n();
    }

    public function isAnonymous(): bool
    {
        return $this->Users instanceof AnonymousUser;
    }

    /**
     * Generate HTML from a twig template (in src/templates).
     * The App object is injected into every template as well as langsArr
     */
    public function render(string $template, array $variables): string
    {
        try {
            return $this->getTwig($this->devMode)->render(
                $template,
                array_merge(
                    array(
                        'App' => $this,
                        'langsArr' => $this->getLanguages(),
                        'sessionExpiresAt' => $this->sessionExpiresAt,
                    ),
                    $variables,
                )
            );
        } catch (RuntimeException $e) {
            echo '<h1>Error writing to twig cache directory. Check folder permissions.</h1>';
            echo '<h2>Error message: ' . Tools::eLabHtmlspecialchars($e->getMessage()) . '</h2>';
            exit;
        }
    }

    /**
     * Get the lang of our current user
     */
    public function getLang(): string
    {
        // if we have an authenticated user, use their lang setting
        if ($this->Users instanceof AuthenticatedUser) {
            return $this->Users->userData['lang'];
        }
        $languages = $this->getLanguages();
        // Recheck session values in case the policy has changed since they were saved.
        if ($this->Session->has('lang') && array_key_exists($this->Session->get('lang'), $languages)) {
            return $this->Session->get('lang');
        }
        $default = $this->Config->configArr['lang'];
        if (array_key_exists($default, $languages)) {
            return $default;
        }
        return (string) (array_key_first($languages) ?? Language::EnglishGB->value);
    }

    public function getLanguages(): array
    {
        return $this->Users instanceof AuthenticatedUser
            ? Language::getAllHuman()
            : $this->Config->getAllowedUnauthenticatedLanguages();
    }

    public function setLang(Language $language): void
    {
        if (array_key_exists($language->value, $this->getLanguages())) {
            $this->Session->set('lang', $language->value);
        }
    }

    /** @psalm-suppress PossiblyUnusedMethod this method is used in twig templates */
    public function getJsLang(): string
    {
        $Language = Language::tryFrom($this->getLang()) ?? Language::EnglishGB;
        return $Language->toCalendar();
    }

    public static function getWhatsnewLink(int $installedVersionInt): string
    {
        // we want to have a version number like 50100 for 5.1, we do not care about the patch number
        $baseVersion = intdiv($installedVersionInt, 100) * 100;
        return sprintf('https://www.deltablot.com/posts/release-%d', $baseVersion);
    }

    public function getResponseFromException(Exception $e): Response
    {
        $userid = $this->Session->get('userid') ?? -1;
        $requestId = $_SERVER['ELABFTW_REQUEST_ID'] ?? '';

        if ($e instanceof AppException) {
            $e->emitLog($this->Log, $userid);
            $message = $e->getHttpCode() >= Response::HTTP_INTERNAL_SERVER_ERROR
                ? Messages::CriticalError->toHuman()
                : $e->getMessage();

            return $this->getErrorResponse($message, $e->getHttpCode(), $requestId);
        }

        // thrown by InputBag when a parameter doesn't have the expected type
        // Twig wraps the exceptions thrown while rendering a template
        $cause = $e instanceof RuntimeError ? $e->getPrevious() : $e;
        if ($cause instanceof BadRequestException) {
            return $this->getErrorResponse($cause->getMessage(), Response::HTTP_BAD_REQUEST, $requestId);
        }

        $this->Log->error('', array(
            array('userid' => $userid),
            array('Exception' => $e),
        ));

        $error = Messages::CriticalError;
        return $this->getErrorResponse($error->toHuman(), $error->toHttpCode(), $requestId);
    }

    public function getThemeVariant(): ThemeVariant
    {
        // 1. authenticated user preference
        if ($this->Users instanceof AuthenticatedUser) {
            return ThemeVariant::tryFrom((int) $this->Users->userData['theme_variant'])
                ?? ThemeVariant::Auto;
        }
        // 2. anon & guest preference (cookie)
        $cookie = Filter::intFromCookies($this->Request->cookies, 'theme_variant');
        return ThemeVariant::tryFrom($cookie) ?? ThemeVariant::Auto;
    }

    private function getErrorResponse(string $message, int $status, string $requestId): Response
    {
        return new Response(
            $this->render('error.html', array(
                'error' => $message,
                'requestId' => $requestId,
            )),
            $status,
        );
    }

    private function handleSessionExpiration(): void
    {
        if (!$this->Session->has('is_auth')) {
            return;
        }

        $autologoutTime = (int) $this->Config->configArr['autologout_time'];

        if ($autologoutTime <= 0) {
            $this->Session->remove('session_expires_at');
            return;
        }

        $now = time();
        $expiresAt = (int) ($this->Session->get('session_expires_at') ?? 0);

        if ($expiresAt !== 0 && $expiresAt <= $now) {
            $this->Session->invalidate();
            throw new UnauthorizedException();
        }

        $this->sessionExpiresAt = $now + $autologoutTime;
        $this->Session->set('session_expires_at', $this->sessionExpiresAt);
    }

    /**
     * If a Sysadmin/Admin is impersonating the loaded user, make sure it is still allowed and keep track of it
     */
    private function loadImpersonation(): void
    {
        $Impersonation = new Impersonation(
            $this->Session,
            $this->Config->configArr[Impersonation::CONFIG_KEY] === '1',
        );
        if (!$Impersonation->isActive()) {
            return;
        }
        try {
            $Impersonation->validate();
        } catch (ImproperActionException) {
            // treat any reason to stop as a permission issue: the session will be killed
            throw new ForbiddenException();
        }
        $this->Users->impersonatorId = $Impersonation->getImpersonatorId();
    }

    /**
     * Load a user object in our user field
     */
    private function loadUser(AuthenticatedUser | AnonymousUser $users): void
    {
        $this->Users = $users;
        $Notifications = new UserNotifications($this->Users);
        $this->notifsArr = $Notifications->readAll();
    }

    /**
     * Configure gettext domain
     * @psalm-suppress UnusedFunctionCall
     */
    private function initi18n(): void
    {
        $locale = $this->getLang() . '.utf8';
        $domain = 'messages';
        putenv("LC_ALL=$locale");
        setlocale(LC_ALL, $locale);
        bindtextdomain($domain, dirname(__DIR__, 2) . '/src/langs');
        bind_textdomain_codeset($domain, 'UTF-8');
        textdomain($domain);
    }
}
