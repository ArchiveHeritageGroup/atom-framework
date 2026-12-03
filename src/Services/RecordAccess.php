<?php

declare(strict_types=1);

namespace AtomExtensions\Services;

use AtomExtensions\Services\Search\SearchAccessFilterService;

/**
 * One access rule for every AHG endpoint that hands out record content outside
 * AtoM's own pages: chatbot and AI answers, text extraction, JSON helpers.
 *
 * Before this (security review, 3 Dec 2026) each endpoint chose its own subset
 * of checks: some looked only at publication status, some at the AHG
 * restrictions, and none at AtoM's group and user permissions. A record a
 * visitor could not open could still be quoted, extracted or listed to them.
 *
 * Rules, for the current user (anonymous = AtoM's anonymous group):
 *  - a description: AtoM "read" (which also requires "viewDraft" for drafts),
 *    and not hidden by classification, donor restriction, full embargo or ODRL
 *    (plus ICIP when asked, as lists do);
 *  - a file's content: the description above, plus the embargo types that
 *    withhold files, PREMIS rights, and AtoM readMaster / readReference.
 *    A text master also needs a signed-in user unless the site publishes them,
 *    the same as digitalobject/view and the media download.
 *
 * Every check fails closed: an error means "no".
 */
final class RecordAccess
{
    private const MASTER_ID = 140;
    private const REFERENCE_ID = 141;
    private const TEXT_MEDIA_ID = 137;

    /**
     * Whether the current user may read this description, as its own page
     * decides (ICIP is left to the page's acknowledgement flow).
     */
    public static function canReadRecord(int $objectId): bool
    {
        try {
            if ($objectId <= 1 || !class_exists('\QubitAcl') || !class_exists('\QubitInformationObject')) {
                return false;
            }
            if (SearchAccessFilterService::getInstance()->isRestricted($objectId, self::userId())) {
                return false;
            }
            $resource = \QubitInformationObject::getById($objectId);

            return null !== $resource && \QubitAcl::check($resource, 'read');
        } catch (\Throwable $e) {
            error_log('record_access.check_failed: '.$e->getMessage());

            return false;
        }
    }

    /**
     * The ids the current user may read, in the order given. For lists and
     * answers built from many records: ICIP-protected records are left out too,
     * since no acknowledgement step runs there.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    public static function readableRecordIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($id) => $id > 1)));
        if ([] === $ids) {
            return [];
        }

        try {
            if (!class_exists('\QubitAcl') || !class_exists('\QubitInformationObject')) {
                return [];
            }
            $restricted = array_flip(array_map('intval', SearchAccessFilterService::getInstance()->getRestrictedObjectIds(self::userId(), true)));

            $out = [];
            foreach ($ids as $id) {
                if (isset($restricted[$id])) {
                    continue;
                }
                $resource = \QubitInformationObject::getById($id);
                if (null !== $resource && \QubitAcl::check($resource, 'read')) {
                    $out[] = $id;
                }
            }

            return $out;
        } catch (\Throwable $e) {
            error_log('record_access.check_failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Whether the current user may have the content (bytes or extracted text)
     * of this digital object. Derivatives are judged as reference copies of
     * their master's description.
     */
    public static function canReadFile(int $digitalObjectId): bool
    {
        try {
            if (!class_exists('\QubitDigitalObject') || !class_exists('\QubitAcl')) {
                return false;
            }

            $do = \QubitDigitalObject::getById($digitalObjectId);
            if (null === $do) {
                return false;
            }
            $isMaster = empty($do->parentId);
            $usageId = $isMaster ? self::MASTER_ID : ((int) $do->usageId ?: self::REFERENCE_ID);
            $isText = self::TEXT_MEDIA_ID === (int) $do->mediaTypeId;

            $master = $do;
            for ($i = 0; !$isMaster && !empty($master->parentId) && $i < 5; ++$i) {
                $master = \QubitDigitalObject::getById((int) $master->parentId);
                if (null === $master) {
                    return false;
                }
            }
            $resource = $master->object;
            if (null === $resource || !isset($resource->id) || !self::canReadRecord((int) $resource->id)) {
                return false;
            }

            $user = \sfContext::getInstance()->getUser();
            $isAdmin = $user->isAdministrator();
            $userId = self::userId();

            if (!$isAdmin && SearchAccessFilterService::getInstance()->isFileEmbargoed((int) $resource->id, $usageId, $userId)
                && !($userId && \QubitAcl::check($resource, 'update'))) {
                return false;
            }

            if (class_exists('\QubitGrantedRight')) {
                $reason = null;
                if (!\QubitGrantedRight::checkPremis($resource->id, $isMaster ? 'readMaster' : 'readReference', $reason)) {
                    return false;
                }
            }

            if ($isMaster) {
                // Stock AtoM grants readMaster on every text object, so a document
                // master also needs a signed-in user unless the site publishes them.
                if ($isText && !$user->isAuthenticated() && !AhgSettingsService::getBool('allow_public_text_masters', false)) {
                    return false;
                }

                return \QubitAcl::check($resource, 'readMaster');
            }

            return 142 === $usageId || \QubitAcl::check($resource, 'readReference');
        } catch (\Throwable $e) {
            error_log('record_access.file_check_failed: '.$e->getMessage());

            return false;
        }
    }

    private static function userId(): ?int
    {
        if (!class_exists('\sfContext') || !\sfContext::hasInstance()) {
            return null;
        }
        $user = \sfContext::getInstance()->getUser();
        $id = $user->isAuthenticated() ? $user->getAttribute('user_id') : null;

        return $id ? (int) $id : null;
    }
}
