<?php

declare(strict_types=1);

namespace TraceXact;

use Closure;
use flight\Engine;
use flight\net\Request;
use flight\net\Route;
use PDO;
use Stripe\HttpClient\ClientInterface;
use Throwable;
use TraceXact\Services\Accounts;
use TraceXact\Services\Cart;
use TraceXact\Services\Checkout;
use TraceXact\Services\CustomerOrders;
use TraceXact\Services\MockPayments;
use TraceXact\Services\OrderDesk;
use TraceXact\Services\OrderMails;
use TraceXact\Services\PasswordReset;
use TraceXact\Services\PaymentEvents;
use TraceXact\Config\ConfigError;
use TraceXact\Config\PaymentSettings;
use TraceXact\Config\Settings;
use TraceXact\Data\About;
use TraceXact\Data\Carts;
use TraceXact\Data\Catalog;
use TraceXact\Data\Connection;
use TraceXact\Data\HandledEvents;
use TraceXact\Data\MockSessions;
use TraceXact\Data\Orders;
use TraceXact\Data\OrderSteps;
use TraceXact\Data\PasswordResets;
use TraceXact\Data\PositionedRecords;
use TraceXact\Data\Database;
use TraceXact\Data\RateLimitBuckets;
use TraceXact\Data\StaffOrders;
use TraceXact\Data\RefreshTokens;
use TraceXact\Data\Users;
use TraceXact\Http\AfterAnswer;
use TraceXact\Http\Cookies;
use TraceXact\Http\Errors;
use TraceXact\Http\Problem;
use TraceXact\Mail\Letters;
use TraceXact\Mail\Mailer;
use TraceXact\Mail\SmtpMailer;
use TraceXact\Payments\MockProvider;
use TraceXact\Payments\MockSignature;
use TraceXact\Payments\StripeProvider;
use TraceXact\Routes\AccountRoutes;
use TraceXact\Routes\AdminContentRoutes;
use TraceXact\Routes\AuthRoutes;
use TraceXact\Routes\CartRoutes;
use TraceXact\Routes\HealthRoutes;
use TraceXact\Routes\OrderRoutes;
use TraceXact\Routes\PaymentRoutes;
use TraceXact\Routes\ShopRoutes;
use TraceXact\Routes\StaffRoutes;
use TraceXact\Security\AccessTokens;
use TraceXact\Security\Gate;
use TraceXact\Security\RateLimiter;
use TraceXact\Security\RefreshChains;
use TraceXact\Security\RoleGuard;
use TraceXact\Security\SameOrigin;
use TraceXact\Security\SignedIn;
use TraceXact\Time\Clock;
use TraceXact\Time\SystemClock;

/**
 * This class builds the API and runs one request through it.
 */
final readonly class App
{
    private function __construct(
        public Engine $engine,
        private Gate $gate,
        private SignedIn $signedIn,
        private bool $debug,
        private AfterAnswer $afterAnswer,
    ) {}

    /**
     * @param ?Closure(): PDO $connect It opens the database. Tests pass their own.
     * @param ?Closure(): bool $sweepNow It says whether a try also deletes old rate limit rows.
     * @param ?ClientInterface $stripeHttp It sends the requests to Stripe. Tests pass their own.
     * @param ?Mailer $mailer It sends the mails. Tests pass their own.
     */
    public static function create(
        Settings $settings,
        ?Closure $connect = null,
        ?Clock $clock = null,
        ?Closure $sweepNow = null,
        ?ClientInterface $stripeHttp = null,
        ?Mailer $mailer = null,
    ): self {
        $app = new Engine();

        // Exceptions reach handle(). It answers with a problem instead of Flight's page.
        $app->set('flight.handle_errors', false);
        // A request's method is the one it was sent with. No header or field can change it.
        // Flight applies the setting only when start() runs. The gate reads the request before
        // that. The switch on Request is set here too.
        $app->set('flight.allow_method_override', false);
        Request::$allowMethodOverride = false;

        $app->map('notFound', static function () use ($app): void {
            Problem::send($app, 404);
        });
        $app->map('methodNotFound', static function (Route $route) use ($app): void {
            $app->response()->header('Allow', implode(', ', $route->methods));
            Problem::send($app, 405);
        });

        $db = new Connection($connect ?? static fn(): PDO => Database::connect($settings->database));
        $clock ??= new SystemClock();
        $users = new Users($db);
        $tokens = new AccessTokens($settings->secret, $clock);
        $refreshTokens = new RefreshTokens($db);
        $chains = new RefreshChains($db, $refreshTokens, $clock);
        $accounts = new Accounts($db, $users, $chains);
        $limiter = new RateLimiter(
            $db,
            new RateLimitBuckets($db),
            $settings->secret,
            $clock,
            $sweepNow ?? RateLimiter::sometimes(),
            $settings->rateLimits,
        );
        $signedIn = new SignedIn();
        $origin = new SameOrigin($settings->appOrigin);
        $catalog = new Catalog($db);
        $portfolio = PositionedRecords::portfolio($db);
        $team = PositionedRecords::team($db);
        $about = new About($db);
        $afterAnswer = new AfterAnswer();
        $mailer ??= new SmtpMailer($settings->mail);
        $letters = new Letters($settings->appOrigin);

        HealthRoutes::register($app, $db, $limiter);
        (new AuthRoutes(
            $app,
            $accounts,
            $tokens,
            $chains,
            $limiter,
            $origin,
            new Cookies($settings->secureCookies()),
            $signedIn,
            new PasswordReset($db, $users, new PasswordResets($db), $refreshTokens, $mailer, $letters, $clock),
            $afterAnswer,
            $clock,
        ))->register();
        $guard = new RoleGuard($origin, $signedIn, $limiter);
        (new AccountRoutes($app, $accounts, $signedIn, $guard))->register();
        (new ShopRoutes($app, $catalog, $portfolio, $team, $about, $limiter))->register();
        $carts = new Carts($db);
        $cart = new Cart($db, $carts);
        (new CartRoutes($app, $cart, $signedIn, $origin))->register();
        $orderSteps = new OrderSteps($db);
        $orders = new Orders($db, $orderSteps);
        $mock = $settings->payments->provider === PaymentSettings::MOCK
            ? new MockProvider(
                new MockSessions($db),
                new MockSignature($settings->payments->webhookSecret, $clock),
                $settings->appOrigin,
            )
            : null;
        $provider = $mock ?? new StripeProvider($settings->payments, $settings->appOrigin, $stripeHttp);
        $orderMails = new OrderMails($orders, $users, $mailer, $letters);
        $events = new PaymentEvents(
            $db,
            $carts,
            $orders,
            new HandledEvents($db),
            $provider,
            $clock,
            $afterAnswer,
            $orderMails,
        );
        (new PaymentRoutes(
            $app,
            new Checkout($db, $cart, $carts, $orders, $provider, $clock),
            $events,
            $provider,
            $mock === null ? null : new MockPayments($mock, $orders, $events, $clock),
            $limiter,
            $signedIn,
            $origin,
        ))->register();
        (new OrderRoutes($app, new CustomerOrders($orders, $orderSteps, $provider, $clock), $limiter, $signedIn))
            ->register();
        (new StaffRoutes(
            $app,
            new OrderDesk($db, $orders, $orderSteps, new StaffOrders($db), $clock, $afterAnswer, $orderMails),
            $guard,
        ))->register();
        (new AdminContentRoutes($app, $catalog, $portfolio, $team, $about, $guard))->register();

        return new self($app, new Gate($tokens, $users), $signedIn, $settings->debug, $afterAnswer);
    }

    /**
     * The front controller calls only this.
     */
    public static function run(): void
    {
        try {
            $settings = Settings::fromEnvironment();
        } catch (ConfigError $e) {
            // The start script stops a bad setting first. This catches one that changed later.
            error_log($e->getMessage());
            $app = new Engine();
            self::secureHeaders($app);
            Problem::send($app, 500);

            return;
        }

        self::create($settings)->handle();
    }

    /**
     * This method runs one request. The gate goes first. The route comes after it. Mails go out once
     * the answer is sent.
     */
    public function handle(string $bodyStream = 'php://input'): void
    {
        self::secureHeaders($this->engine);
        $buffers = ob_get_level();

        try {
            $passage = $this->gate->check($this->engine->request(), $bodyStream);

            if ($passage->refusal !== null) {
                Problem::send($this->engine, $passage->refusal);

                return;
            }

            if ($passage->user !== null) {
                $this->signedIn->set($passage->user);
            }

            $this->engine->start();
        } catch (Throwable $e) {
            // Flight may have left its own output buffer open. Whatever a route had written goes.
            while (ob_get_level() > $buffers) {
                ob_end_clean();
            }

            Errors::report($this->engine, $e, $this->debug);
        }

        $this->afterAnswer->run();
    }

    private static function secureHeaders(Engine $app): void
    {
        $app->response()
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'no-store');
    }
}
