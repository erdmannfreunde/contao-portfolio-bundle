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
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\CacheableVoterInterface;

/**
 * Only allows portfolio items in archives the back end user has access to.
 *
 * Does not extend the data container voters of Contao 5.3, so it works with
 * Contao 5.1 and 5.2 as well.
 */
class PortfolioAccessVoter implements CacheableVoterInterface
{
    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    public function supportsAttribute(string $attribute): bool
    {
        return 'contao_dc.tl_portfolio' === $attribute;
    }

    public function supportsType(string $subjectType): bool
    {
        return \in_array($subjectType, [CreateAction::class, ReadAction::class, UpdateAction::class, DeleteAction::class], true);
    }

    public function vote(TokenInterface $token, $subject, array $attributes): int
    {
        if (!\in_array('contao_dc.tl_portfolio', $attributes, true) || !$this->supportsType(get_debug_type($subject))) {
            return self::ACCESS_ABSTAIN;
        }

        return $this->hasAccess($token, $subject) ? self::ACCESS_ABSTAIN : self::ACCESS_DENIED;
    }

    private function hasAccess(TokenInterface $token, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        if (!$this->accessDecisionManager->decide($token, ['contao_user.modules.portfolio'])) {
            return false;
        }

        $pids = [$action instanceof CreateAction ? (int) $action->getNewPid() : (int) $action->getCurrentPid()];

        // The item is moved to another archive
        if ($action instanceof UpdateAction && ($newPid = (int) $action->getNewPid()) && $newPid !== $pids[0]) {
            $pids[] = $newPid;
        }

        foreach ($pids as $pid) {
            if (!$this->accessDecisionManager->decide($token, ['contao_user.portfolio'], $pid)) {
                return false;
            }
        }

        return true;
    }
}
