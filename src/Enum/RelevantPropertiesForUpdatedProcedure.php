<?php

declare(strict_types=1);

/**
 * This file is part of the package demosplan.
 *
 * (c) 2010-present DEMOS plan GmbH, for more information see the license file.
 *
 * All rights reserved
 */

namespace DemosEurope\DemosplanAddon\XBeteiligung\Enum;

enum RelevantPropertiesForUpdatedProcedure: string
{
    case Name = 'name';
    case Orga = 'orga';
    case Desc = 'desc';
    case ExternalDesc = 'externalDesc';
    case StartDate = 'startDate';
    case EndDate = 'endDate';
    case Key = 'key'; // name of procedure phase
    case BoundingBox = 'mapExtent'; // why mapExtend? see here: DPLAN-2012
    case Territory = 'territory'; // geoJson FG for Geltungsbereich
    case File = 'file';
    case CurrentSlug = 'currentSlug'; // public procedure url
    case XtaPlanId = 'xtaPlanId'; // planID of the linked Cockpit procedure
    case Enabled = 'enabled'; // category (element) is enabled in procedure
    case Permission = 'permission'; // category (element) is restricted to public or institutions
    case Organisations = 'organisations'; // category (element) is restricted to certain institutions
    case NewSingleDocument = 'new_single_document';
    case DeleteSingleDocument = 'delete_single_document';
    case UpdateSingleDocument = 'update_single_document';
    //case NewParagraph = 'NewParagraph'; work in progress

    public static function propertyHasChanged(array $changeSet): bool
    {
        foreach ($changeSet as $propertyName => $propertyValue) {
            if (null !== self::tryFrom($propertyName)) {
                return true;
            }
        }

        return false;
    }
}
