<?php

namespace Drupal\domain\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\domain\DomainNegotiationContext;
use Symfony\Component\Routing\Route;

/**
 * Provides a global access check to ensure inactive domains are restricted.
 */
class DomainAccessCheck implements DomainAccessCheckInterface {

  public function __construct(
    protected DomainNegotiationContext $domainNegotiationContext,
    protected ConfigFactoryInterface $configFactory,
    protected PathMatcherInterface $pathMatcher,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function applies(Route $route) {
    // Every route is checked. Whether its path is one that inactive domains
    // keep open is decided at request time, see checkRouteAccess(), so a
    // change of that setting needs no router rebuild.
    return TRUE;
  }

  /**
   * Checks access to a route on the active domain.
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user account.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The route match, with its parameters.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed when the domain is active, when the user may see inactive
   *   domains, or when the path is one that inactive domains keep open.
   */
  public function checkRouteAccess(AccountInterface $account, RouteMatchInterface $route_match): AccessResultInterface {
    $result = $this->access($account);
    if ($result->isAllowed()) {
      return $result;
    }
    // Only now, on an inactive domain, compare the route with the paths
    // that inactive domains keep open. The setting may list the route
    // pattern, like /user/reset/{uid}/{timestamp}/{hash}, or a path, like
    // /user/reset/* or /node/5.
    $settings = $this->configFactory->get('domain.settings');
    $route = $route_match->getRouteObject();
    if (
      ($route !== NULL && !$this->checkPath($route->getPath()))
      || !$this->checkPath('/' . Url::fromRouteMatch($route_match)->getInternalPath())
    ) {
      return AccessResult::allowed()->addCacheContexts(['domain'])->addCacheableDependency($settings);
    }
    // Not allowed: the answer also depends on the setting.
    return AccessResult::neutral()->addCacheableDependency($result)->addCacheableDependency($settings);
  }

  /**
   * {@inheritdoc}
   */
  public function checkPath($path) {
    // Do not directly send null value to preg_quote().
    $allowed_paths = $this->configFactory->get('domain.settings')->get('login_paths') ?? '';
    return !$this->pathMatcher->matchPath($path, $allowed_paths);
  }

  /**
   * {@inheritdoc}
   */
  public function access(AccountInterface $account) {
    $domain = $this->domainNegotiationContext->getDomain();
    // No domain, let it pass.
    if (is_null($domain)) {
      return AccessResult::allowed()->addCacheContexts(['domain']);
    }
    // Active domain, let it pass.
    if ($domain->status()) {
      return AccessResult::allowed()->addCacheContexts(['domain']);
    }
    // Inactive domain, require permissions.
    else {
      $permissions = ['administer domains', 'access inactive domains'];
      $operator = 'OR';
      return AccessResult::allowedIfHasPermissions($account, $permissions, $operator)->addCacheContexts(['domain']);
    }
  }

}
