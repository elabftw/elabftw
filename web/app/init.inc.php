<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 */

namespace Elabftw\Elabftw;

use Elabftw\Auth\AccessKeyDownloadValidator;
use Elabftw\Auth\AccessKeyVisitor;
use Elabftw\Auth\AnonymousLoginValidator;
use Elabftw\Auth\Cookie;
use Elabftw\Auth\CookieLogin;
use Elabftw\Auth\CookieToken;
use Elabftw\Auth\LoginHelper;
use Elabftw\Auth\SamlSession;
use Elabftw\Auth\UserLoginValidator;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\Language;
use Elabftw\Exceptions\DatabaseErrorException;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\DatabaseNotInstalledException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnauthorizedException;
use Elabftw\Models\Config;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\Users;
use Elabftw\Services\Filter;
use Elabftw\Services\TeamFinder;
use Exception;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;

use function basename;
use function dirname;
use function header;
use function in_array;
use function setcookie;
use function str_starts_with;
use function stripos;
use function time;
use function array_map;

/**
 *   _       _ _
 *  (_)_ __ (_) |_
 *  | | '_ \| | __|
 *  | | | | | | |_
 *  |_|_| |_|_|\__|
 *
 * This must be included on top of every page.
 * It is the entrypoint of the app.
 */
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$Request = Request::createFromGlobals();
// refuse SAML logout requests that can never be processed before a session is created for them
$Rejection = SamlSloRequestGuard::getRejection($Request);
if ($Rejection !== null) {
    $Rejection->send();
    exit;
}
$Session = new Session();
$Session->start();
$Request->setSession($Session);

try {
    // this allows us to write to stdout/stderr aka access/error logs of nginx
    $Logger = App::getDefaultLogger();

    // Config::getConfig() will make the first SQL request
    // PDO will throw an exception if the SQL structure is not imported yet
    try {
        $Config = Config::getConfig();
    } catch (DatabaseErrorException | DatabaseNotInstalledException | PDOException $e) {
        $Logger->critical('', array('Exception' => $e));
        throw new ImproperActionException('<html><body style="padding:8vmin;background-color: #dbdbdb;color: #343434;font-family: sans-serif"><h1>Error connecting to MySQL server</h1><h2>Possible solutions:</h2><ul style="line-height:150%"><li>Make sure the database is initialized with <code style="background-color: black;color:white;padding:5px;border-radius: 5px;font-weight: bold">docker exec elabftw bin/init db:install</code></li><li>Make sure hostname and credentials for MySQL are correctly configured through environment variables</li><li>Make sure the database is operational and reachable (firewalls)</li></ul></body></html>');
    }

    // Show helpful screen if database schema needs update
    // throws InvalidSchemaException if schema is incorrect
    $Migrations = new Migrations(
        FsTools::getFs(dirname(__DIR__, 2) . '/src/sql'),
        useBuildInfo: !Env::asBool('DEV_MODE'),
    );
    new SchemaVersionChecker((int) $Config->configArr['schema'], $Migrations)->checkSchema();

    SamlSession::invalidateIfRevoked($Session);

    // CSRF
    $Csrf = new Csrf($Request);
    if ($Session->has('csrf')) {
        // if a token is already present in session, add it into the class
        $Csrf->setToken($Session->get('csrf'));
    } else {
        // or generate a new one and add it into the session
        $Session->set('csrf', $Csrf->getToken());
    }
    // CSRF doesn't apply to SAML Assertion Consumer Service endpoint
    $isSamlAcs = basename($Request->getScriptName()) === 'LoginController.php'
        && $Request->query->has('acs')
        && $Request->request->has('SAMLResponse');

    if (!$isSamlAcs) {
        $Csrf->validate();
    }
    // END CSRF

    $App = new App($Request, $Session, $Config, $Logger, new Users(), Env::asBool('DEV_MODE'), Env::asBool('DEMO_MODE'));
    //-*-*-*-*-*-*-**-*-*-*-*-*-*-*-*-*-*-*-*-*-*-*-*-//
    //     ____          _                            //
    //    / ___|___ _ __| |__   ___ _ __ _   _ ___    //
    //   | |   / _ \ '__| '_ \ / _ \ '__| | | / __|   //
    //   | |___  __/ |  | |_) |  __/ |  | |_| \__ \   //
    //    \____\___|_|  |_.__/ \___|_|   \__,_|___/   //
    //                                                //
    //-*-*-*-*-*-*-**-*-*-*-*-*-*-*-*-*-*-*-*-*-*-*-*-//
    // pages where you don't need to be logged in
    // only the script name, not the path because we use basename() on it
    $nologinArr = array(
        // the api can be access with session or token (or only token for v1) so we skip auth here to do it later with custom logic
        'ApiController.php',
        'change-pass.php',
        'index.php',
        'login.php',
        'logout.php',
        'LoginController.php',
        'metadata.php',
        'register.php',
        'RegisterController.php',
        'UnauthRequestHandler.php',
        'ResetPasswordController.php',
    );

    $requestUser = null;

    if (
        !in_array(basename($Request->getScriptName()), $nologinArr, true)
        && !$Session->has('is_auth')
    ) {
        $page = basename($Request->getScriptName());
        $accessKey = $Request->query->getString('access_key');

        if (
            $accessKey !== ''
            && $Request->query->getString('mode') === 'view'
            && in_array(
                $page,
                array_map(
                    fn(EntityType $type): string => $type->toPage(),
                    EntityType::cases(),
                ),
                true,
            )
        ) {
            $requestUser = new AccessKeyVisitor(
                new TeamFinder(
                    $page,
                    $accessKey,
                ),
                new AnonymousLoginValidator(
                    (bool) $App->Config->configArr['anon_users'],
                ),
            )->getUser();
        } elseif (
            $accessKey !== ''
            && $page === 'download.php'
        ) {
            $teamId = new AccessKeyDownloadValidator()->validate(
                $accessKey,
                $Request->query->getString('f'),
            );

            new AnonymousLoginValidator(
                (bool) $App->Config->configArr['anon_users'],
            )->validate($teamId);

            $requestUser = new AnonymousUser(
                $teamId,
                Language::EnglishGB,
            );
        } else {
            $cookie = new Cookie(
                (int) $App->Config->configArr['cookie_validity_time'],
                new CookieToken($Request->cookies->getString('token')),
            );
            $context = new CookieLogin(
                $cookie,
                new UserLoginValidator(),
                Filter::intFromCookies($Request->cookies, 'token_team'),
            )->getContext();

            new LoginHelper(
                $context,
                $Session,
                (int) $App->Config->configArr['cookie_validity_time'],
            )->login(samlSession: $cookie->getSamlSession());
        }
    }

    $App->boot($requestUser);


} catch (UnauthorizedException $e) {
    if (isset($App) && $Session->get('is_anon') === 1) {
        // Boot with an explicit user to initialize data required by the error template.
        $App->boot(new AnonymousUser(
            $Session->get('team'),
            Language::tryFrom($App->getLang()) ?? Language::EnglishGB,
        ));

        $Response = $App->getResponseFromException($e);
        $Response->setStatusCode(Response::HTTP_FORBIDDEN);
        $Response->send();
        exit;
    }

    // a SAML logout message is answered here: going to the logout page could start a new logout with the IdP, and loop
    if (SamlSloRequestGuard::isSloRequest($Request)) {
        SamlSloRequestGuard::getErrorResponse('SAML Single Logout request refused.', Response::HTTP_FORBIDDEN)->send();
        exit;
    }

    // KICK USER TO LOGOUT PAGE THAT WILL REDIRECT TO LOGIN PAGE
    $cookieOptions = array(
        'expires' => time() + 30,
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    );
    // 1 is unauth or session expired, this is here to show a friendly message of the login page after an invalid request
    setcookie('kickreason', '1', $cookieOptions);

    // maybe we clicked an email link and we want to be redirected to the page upon successful login
    // so we store the url in a cookie expiring in 5 minutes to redirect to it after login
    // don't store a redirect cookie if we have been logged out and the redirect is to a controller page (or the logout page)
    if (!stripos($Request->getRequestUri(), 'controllers') && !stripos($Request->getRequestUri(), 'logout')) {
        $cookieOptions = array(
            'expires' => time() + 300,
            'path' => '/',
            'domain' => '',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        );
        setcookie('elab_redirect', $Request->getRequestUri(), $cookieOptions);
    }

    // used by ajax requests to detect a timed out session
    header('X-Elab-Need-Auth: 1');
    // don't send a GET app/logout.php if it's an ajax call because it messes up the jquery ajax
    if ($Request->headers->get('X-Requested-With') !== 'XMLHttpRequest') {
        header('Location: /app/logout.php?keep_redirect=1');
    }
    exit;
} catch (ForbiddenException $e) {
    // a request refused for an authenticated user, e.g. while impersonating: the session stays valid
    $Response = str_starts_with($Request->getPathInfo(), '/api/')
        ? new JsonResponse(array(
            'code' => $e->getHttpCode(),
            'message' => $e->getMessage(),
            'description' => $e->getDescription(),
        ), $e->getHttpCode())
        : $App->getResponseFromException($e);
    $Response->send();
    exit;
} catch (Exception $e) {
    // if something went wrong here it should stop whatever is after
    $Response = new Response();
    $Response->setStatusCode(500);
    $Response->setContent($e->getMessage());
    $Response->headers->set('Content-Type', 'text/html; charset=UTF-8');
    $Response->send();
    exit;
}
