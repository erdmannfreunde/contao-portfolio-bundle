<?php

declare(strict_types=1);

/*
 * Contao Portfolio Bundle for Contao Open Source CMS.
 * @copyright  Copyright (c) Erdmann & Freunde
 * @author     Erdmann & Freunde <https://erdmann-freunde.de>
 * @license    MIT
 * @link       http://github.com/erdmannfreunde/contao-portfolio-bundle
 */

namespace EuF\PortfolioBundle\Security\Voter;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\CacheableVoterInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Only allows content elements of portfolio items in archives the back end
 * user has access to.
 *
 * Does not extend the data container voters of Contao 5.3, so it works with
 * Contao 5.1 and 5.2 as well.
 */
class PortfolioContentVoter implements CacheableVoterInterface, ResetInterface
{
    private array $archives = [];

    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager, private readonly Connection $connection)
    {
    }

    public function reset(): void
    {
        $this->archives = [];
    }

    public function supportsAttribute(string $attribute): bool
    {
        return 'contao_dc.tl_content' === $attribute;
    }

    public function supportsType(string $subjectType): bool
    {
        return \in_array($subjectType, [CreateAction::class, ReadAction::class, UpdateAction::class, DeleteAction::class], true);
    }

    public function vote(TokenInterface $token, $subject, array $attributes): int
    {
        if (!\in_array('contao_dc.tl_content', $attributes, true) || !$this->supportsType(get_debug_type($subject))) {
            return self::ACCESS_ABSTAIN;
        }

        return $this->hasAccess($token, $subject) ? self::ACCESS_ABSTAIN : self::ACCESS_DENIED;
    }

    private function hasAccess(TokenInterface $token, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        if (!$action instanceof CreateAction && !$this->hasAccessToParent($token, $action->getCurrent())) {
            return false;
        }

        // No need to check the new record if the parent did not change
        if ($action instanceof ReadAction || $action instanceof DeleteAction || (!isset($action->getNew()['ptable']) && !isset($action->getNew()['pid']))) {
            return true;
        }

        return $this->hasAccessToParent($token, array_replace($action instanceof CreateAction ? [] : $action->getCurrent(), $action->getNew()));
    }

    private function hasAccessToParent(TokenInterface $token, array $record): bool
    {
        if (!isset($record['ptable'], $record['pid'])) {
            return true;
        }

        $key = $record['ptable'].'.'.$record['pid'];

        if (!\array_key_exists($key, $this->archives)) {
            $this->archives[$key] = $this->findArchiveId($record['ptable'], (int) $record['pid']);
        }

        // Not an element of a portfolio item
        if (null === $this->archives[$key]) {
            return true;
        }

        return $this->archives[$key]
            && $this->accessDecisionManager->decide($token, ['contao_user.modules.portfolio'])
            && $this->accessDecisionManager->decide($token, ['contao_user.portfolio'], $this->archives[$key]);
    }

    /**
     * Returns the archive ID for elements of portfolio items, null for other
     * elements and 0 if a parent record does not exist.
     */
    private function findArchiveId(string $ptable, int $pid): int|null
    {
        $visited = [];

        // Nested elements (Contao 5.3+): find the parent of the top-level element
        while ('tl_content' === $ptable) {
            if (isset($visited[$pid]) || false === ($parent = $this->connection->fetchAssociative('SELECT pid, ptable FROM tl_content WHERE id = ?', [$pid]))) {
                return 0;
            }

            $visited[$pid] = true;
            [$ptable, $pid] = [$parent['ptable'], (int) $parent['pid']];
        }

        if ('tl_portfolio' !== $ptable) {
            return null;
        }

        return (int) $this->connection->fetchOne('SELECT pid FROM tl_portfolio WHERE id = ?', [$pid]);
    }
}
