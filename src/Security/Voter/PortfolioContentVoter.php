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

use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDynamicPtableVoter;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Only allows content elements of portfolio items in archives the back end
 * user has access to.
 */
class PortfolioContentVoter extends AbstractDynamicPtableVoter
{
    private array $archives = [];

    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager, private readonly Connection $connection)
    {
        parent::__construct($connection);
    }

    public function reset(): void
    {
        parent::reset();

        $this->archives = [];
    }

    protected function getTable(): string
    {
        return 'tl_content';
    }

    protected function hasAccessToRecord(TokenInterface $token, string $table, int $id): bool
    {
        if ('tl_portfolio' !== $table) {
            return true;
        }

        if (!$this->accessDecisionManager->decide($token, ['contao_user.modules.portfolio'])) {
            return false;
        }

        $archiveId = $this->getArchiveId($id);

        return $archiveId && $this->accessDecisionManager->decide($token, ['contao_user.portfolio'], $archiveId);
    }

    private function getArchiveId(int $itemId): int
    {
        if (!isset($this->archives[$itemId])) {
            $this->archives[$itemId] = (int) $this->connection->fetchOne('SELECT pid FROM tl_portfolio WHERE id = ?', [$itemId]);
        }

        return $this->archives[$itemId];
    }
}
