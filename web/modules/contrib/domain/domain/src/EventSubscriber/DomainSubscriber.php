<?php

namespace Drupal\domain\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\PathProcessor\InboundPathProcessorInterface;
use Drupal\Core\Routing\CacheableRouteProviderInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Session\AccountInterface;
use Drupal\domain\Access\DomainAccessCheckInterface;
use Drupal\domain\DomainInterface;
use Drupal\domain\DomainNegotiatorInterface;
use Drupal\domain\DomainRedirectResponse;
use Drupal\domain\HttpKernel\DomainPathProcessor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sets the domain context for an http request.
 */
class DomainSubscriber implements EventSubscriberInterface {

  /**
   * The Domain storage handler service.
   *
   * @var \Drupal\domain\DomainStorageInterface
   */
  protected $domainStorage;

  public function __construct(
    protected DomainNegotiatorInterface $domainNegotiator,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected DomainAccessCheckInterface $accessCheck,
    protected AccountInterface $account,
    protected RouteProviderInterface $routeProvider,
    // NULL when path prefixes are disabled, see DomainServiceProvider.
    #[Autowire(service: 'domain.prefix_path_processor')]
    protected ?InboundPathProcessorInterface $prefixPathProcessor = NULL,
    // Optional, so that subclasses keep their constructor; see
    // isDestinationDomainAllowed().
    protected ?ConfigFactoryInterface $configFactory = NULL,
  ) {
    $this->domainStorage = $this->entityTypeManager->getStorage('domain');
  }

  /**
   * Sets the domain context of the request.
   *
   * This method also determines the redirect status for the http request.
   *
   * Specifically, here we determine if a redirect is required. That happens
   * in one of two cases: an unauthorized request to an inactive domain is made;
   * a domain alias is set to redirect to its primary domain record.
   *
   * @param \Symfony\Component\HttpKernel\Event\RequestEvent $event
   *   The Event to process.
   *
   * @see domain_alias_domain_request_alter
   */
  public function onKernelRequestDomain(RequestEvent $event) {
    // Negotiate the request and set domain context.
    $domain = $this->domainNegotiator->getActiveDomain();
    if ($domain instanceof DomainInterface) {
      if ($this->routeProvider instanceof CacheableRouteProviderInterface) {
        $this->routeProvider->addExtraCacheKeyPart('domain', $domain->id());
      }
      $redirect_status = $domain->getRedirect();
      $request = $event->getRequest();
      // If domain negotiation asked for a redirect, issue it. Otherwise, a
      // user who may not see an inactive domain goes to the default domain,
      // unless the page is one of the paths that inactive domains keep open,
      // like the login page. Note that Allowed, Neutral, and Failed are the
      // options here. We insist on Allowed.
      if (
        is_null($redirect_status)
        && !$this->accessCheck->access($this->account)->isAllowed()
        && $this->accessCheck->checkPath($this->getUnprefixedPath($request))
      ) {
        $default = $this->domainStorage->loadDefaultDomain();
        // Never send a domain to itself, which would loop.
        if ($default instanceof DomainInterface && $default->id() !== $domain->id()) {
          $domain = $default;
          $redirect_status = Response::HTTP_FOUND;
        }
      }
      if ($redirect_status > 0) {
        $domain_hostname = $domain->getHostname();
        $domain_url = $domain->getUrl();
        // Pass a redirect if necessary.
        if (DomainRedirectResponse::checkTrustedHost($domain_hostname)) {
          $response = new TrustedRedirectResponse($domain_url, $redirect_status);
        }
        else {
          // If the redirect is not to a registered hostname, reject the
          // request.
          $response = new Response(
            'The provided host name is not a valid redirect.',
            Response::HTTP_UNAUTHORIZED
          );
        }
        $event->setResponse($response);
      }
      else {
        // Process destination_domain query parameter (Experimental), only
        // when "Allow domain-scoped destination redirects" is on, like the
        // outbound links that carry it. The setting is read only for the
        // requests that carry both parameters.
        $query = $request->query;
        if (
          ($destination_domain = $query->get('destination_domain'))
          && ($destination = $query->get('destination'))
          && $this->isDestinationDomainAllowed()
        ) {
          $parts = parse_url($destination_domain);
          // Security check: ensure valid URL format with trusted host pattern.
          // This validates against Drupal's trusted host patterns but does not
          // validate that it's a registered domain record - that validation is
          // handled later by the DomainRedirectResponse service.
          if (
            isset($parts['host'])
            && empty($parts['query'])
            && empty($parts['fragment'])
            && DomainRedirectResponse::checkTrustedHost($parts['host'])
          ) {
            $query->set('destination', rtrim($destination_domain, '/') . base_path() . ltrim($destination, '/'));
          }
          else {
            // Invalid or untrusted destination_domain, remove destination.
            $query->remove('destination');
          }
          $query->remove('destination_domain');
        }
      }
    }
  }

  /**
   * Checks whether "Allow domain-scoped destination redirects" is on.
   *
   * @return bool
   *   TRUE when destination_domain may be processed.
   */
  protected function isDestinationDomainAllowed(): bool {
    // A subclass with its own constructor did not pass the service.
    // @phpstan-ignore globalDrupalDependencyInjection.useDependencyInjection
    $this->configFactory ??= \Drupal::configFactory();
    return DomainPathProcessor::allowsDestinationDomain($this->configFactory);
  }

  /**
   * Returns the request path without the domain path prefix.
   *
   * This subscriber runs before routing, so the request path may still carry
   * the prefix of the active domain, like /fr/user/login. The paths that
   * inactive domains keep open are written without it, like /user/login.
   * Only the domain's own processor runs here: language and alias
   * processors need the negotiation that runs after this subscriber.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return string
   *   The path without the domain path prefix.
   */
  protected function getUnprefixedPath(Request $request): string {
    $path = $request->getPathInfo();
    return $this->prefixPathProcessor?->processInbound($path, $request) ?? $path;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    $events = [];
    // This needs to fire very early in the stack, before accounts are cached.
    // Set the priority to 256 to be executed before the language negotiation.
    // See https://www.drupal.org/project/domain/issues/3547029
    $events[KernelEvents::REQUEST][] = ['onKernelRequestDomain', 256];

    return $events;
  }

}
