<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Backend;

use Sritterkh\OidcAuthentication\Provisioning\IdentityRepository;

/**
 * The field "Single sign-on" of frontend and backend users: their identities at providers, as inline records of
 * tx_oidcauthentication_identity. Only administrators can see it ("exclude"; the table is admin-only as well).
 */
final class IdentityField
{
    public const COLUMN = 'tx_oidcauthentication_identities';

    private function __construct() {}

    /**
     * @return array<string, mixed>
     */
    public static function column(string $context): array
    {
        $ll = 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_db.xlf:';

        return [
            'exclude' => true,
            'label' => $ll . 'user.identities',
            'description' => $ll . 'user.identities.description',
            'config' => [
                'type' => 'inline',
                'foreign_table' => IdentityRepository::TABLE,
                'foreign_field' => 'user_uid',
                'foreign_match_fields' => ['context' => $context],
                'appearance' => [
                    'collapseAll' => true,
                    'expandSingle' => true,
                    'useSortable' => false,
                    'showPossibleLocalizationRecords' => false,
                    'newRecordLinkTitle' => $ll . 'user.identities.new',
                ],
            ],
        ];
    }
}
