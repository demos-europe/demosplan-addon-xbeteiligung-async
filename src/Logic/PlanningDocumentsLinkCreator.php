<?php

declare(strict_types=1);

/**
 * This file is part of the package demosplan.
 *
 * (c) 2010-present DEMOS plan GmbH, for more information see the license file.
 *
 * All rights reserved
 */


namespace DemosEurope\DemosplanAddon\XBeteiligung\Logic;


use DemosEurope\DemosplanAddon\Contracts\Entities\CustomerInterface;
use DemosEurope\DemosplanAddon\Contracts\Entities\ElementsInterface;
use DemosEurope\DemosplanAddon\Contracts\Entities\ProcedureInterface;
use DemosEurope\DemosplanAddon\Contracts\Entities\SingleDocumentInterface;
use DemosEurope\DemosplanAddon\Contracts\FileServiceInterface;
use DemosEurope\DemosplanAddon\Contracts\Services\CustomerUrlGeneratorInterface;
use DemosEurope\DemosplanAddon\Contracts\Services\ParagraphServiceInterface;
use DemosEurope\DemosplanAddon\Contracts\ValueObject\FileInfoInterface;
use DemosEurope\DemosplanAddon\XBeteiligung\Soap\Schema\Kernmodul\CodeXBauMimeTypeType;
use DemosEurope\DemosplanAddon\XBeteiligung\Soap\Schema\XBeteiligung\AnhangOderVerlinkungType;
use DemosEurope\DemosplanAddon\XBeteiligung\Soap\Schema\XBeteiligung\CodeVerfahrensunterlagetypType;
use DemosEurope\DemosplanAddon\XBeteiligung\Soap\Schema\XBeteiligung\MetadatenAnlageType;

/**
 * Builds the "Anlagen" (links to planning documents) of outgoing procedure messages.
 *
 * - Called while the message is created inside Doctrine's onFlush, i.e. before the database write. Pending changes
 *   are therefore not visible in the database; XBeteiligungProcedureChanged reports new, updated and deleted
 *   single documents via the add*() methods, and they are merged into what is read from the procedure.
 * - Every message carries the complete list, not only the changes: all visible documents of all enabled
 *   categories of type "file" and "paragraph" that are not restricted to institutions. Other category types are never sent.
 * - Only links are sent (file download URL or public paragraph page), never the files themselves.
 */
class PlanningDocumentsLinkCreator
{
    private const PUBLIC_ACCESS_PERMISSION = 'feature_admin_element_public_access';
    private const SENT_CATEGORIES = [
        ElementsInterface::ELEMENT_CATEGORIES['file'],
        ElementsInterface::ELEMENT_CATEGORIES['paragraph'],
    ];

    /** @var array<string, SingleDocumentInterface> $newSingleDocuments */
    private array $newSingleDocuments = [];
    /** @var array<string, SingleDocumentInterface> $updatedSingleDocuments */
    private array $updatedSingleDocuments = [];
    /** @var array<string, string<int, string>> $deletedSingleDocumentIds */
    private array $deletedSingleDocumentIds = [];

    public function __construct(
        private readonly FileServiceInterface $fileService,
        private readonly CustomerUrlGeneratorInterface $customerUrlGenerator,
        private readonly ParagraphServiceInterface $paragraphService
    )
    {
    }

    public function addNewSingleDocument(string $procedureId, SingleDocumentInterface $newSingleDocument): void
    {
        $this->newSingleDocuments[$procedureId] = $newSingleDocument;
    }

    public function addUpdatedSingleDocument(string $procedureId, SingleDocumentInterface $updatedSingleDocument): void
    {
        $this->updatedSingleDocuments[$procedureId] = $updatedSingleDocument;
    }

    public function addDeletedSingleDocument(string $procedureId, string $deletedSingleDocumentId): void
    {
        if (!array_key_exists($procedureId, $this->deletedSingleDocumentIds)) {
            $this->deletedSingleDocumentIds[$procedureId] = [];
        }
        $this->deletedSingleDocumentIds[$procedureId] =
            array_merge($this->deletedSingleDocumentIds[$procedureId], [$deletedSingleDocumentId]);
    }

    /**
     * @return null|array<int, MetadatenAnlageType>
     */
    public function getPlanningDocuments(ProcedureInterface $procedure): ?array
    {
        $planningDocumentsFromFiles = [];
        $planningDocumentsFromParagraphs = [];
        $elements = $procedure->getElements();
        // Collect the links of ALL enabled categories: append to the lists, never overwrite them.
        foreach ($elements as $element) {
            if (!$element->getEnabled()
                || !in_array($element->getCategory(), self::SENT_CATEGORIES, true)
                || !$this->isVisibleToPublic($element)) {
                continue;
            }
            if ($element->getCategory() === ElementsInterface::ELEMENT_CATEGORIES['file']) {
                $planningDocumentsFromFiles = array_merge(
                    $planningDocumentsFromFiles,
                    $this->handleCategoryFile($element, $procedure->getId(), $procedure->getCustomer())
                );
            }
            if ($element->getCategory() === ElementsInterface::ELEMENT_CATEGORIES['paragraph']) {
                $planningDocumentsFromParagraphs = array_merge(
                    $planningDocumentsFromParagraphs,
                    $this->handleCategoryParagraph($element, $procedure->getId(), $procedure->getCustomer())
                );
            }
        }

        $planningDocuments = array_merge($planningDocumentsFromFiles, $planningDocumentsFromParagraphs);

        return 0 < count($planningDocuments) ? $planningDocuments : null;
    }

    /**
     * Messages go to the public portal, so categories restricted to certain institutions must never be sent.
     */
    public function isVisibleToPublic(ElementsInterface $element): bool
    {
        // the permission is a plain string check, the institutions are loaded from the database: check it last
        return $this->hasPublicPermission($element) && $element->getOrganisations()->isEmpty();
    }

    /**
     * A category with a non-public permission is never sent, whatever institutions are assigned to it.
     */
    public function hasPublicPermission(ElementsInterface $element): bool
    {
        return $element->hasPermission(self::PUBLIC_ACCESS_PERMISSION);
    }

    private function handleCategoryFile(ElementsInterface $element, string $procedureId, ?CustomerInterface $customer): array
    {
        $planningDocuments = [];
        $addedNewDocumentId = null;
        // a new single doc was added
        if (array_key_exists($procedureId, $this->newSingleDocuments)
            && $this->newSingleDocuments[$procedureId]->getElement()?->getId() === $element->getId()
            && '' !== $this->newSingleDocuments[$procedureId]->getDocument()) {
            $planningDocuments[] = $this->createLinkForSingleDoc(
                $element->getTitle(),
                $this->fileService->getFileInfoFromFileString($this->newSingleDocuments[$procedureId]->getDocument()),
                $procedureId,
                $customer
            );
            $addedNewDocumentId = $this->newSingleDocuments[$procedureId]->getId();
        }
        if (0 === count($element->getDocuments())) {
            return $planningDocuments;
        }

        foreach($element->getDocuments() as $singleDocument) {
            // the new single doc was already added above, the element's collection may contain it as well
            if (null !== $addedNewDocumentId && $addedNewDocumentId === $singleDocument->getId()) {
                continue;
            }

            // a single doc was updated
            if (array_key_exists($procedureId, $this->updatedSingleDocuments)
                && $this->updatedSingleDocuments[$procedureId]->getVisible()
                && '' !== $this->updatedSingleDocuments[$procedureId]->getDocument()
                && $this->updatedSingleDocuments[$procedureId]->getId() === $singleDocument->getId()
            ) {
                $planningDocuments[] = $this->createLinkForSingleDoc(
                    $element->getTitle(),
                    $this->fileService->getFileInfoFromFileString($this->updatedSingleDocuments[$procedureId]->getDocument()),
                    $procedureId,
                    $customer
                );
                continue;
            }

            // a single doc or more than one was deleted
            if ([] !== $this->deletedSingleDocumentIds
                && $this->isDocumentScheduledForDeletion($singleDocument, $procedureId)) {
                continue;
            }

            // all not changed single docs
            if ('' === $singleDocument->getDocument() || !$singleDocument->getVisible()) {
                continue;
            }

            $planningDocuments[] = $this->createLinkForSingleDoc(
                $element->getTitle(),
                $this->fileService->getFileInfoFromFileString($singleDocument->getDocument()),
                $procedureId,
                $customer
            );
        }


        return $planningDocuments;
    }

    private function isDocumentScheduledForDeletion(SingleDocumentInterface $singleDocument, string $procedureId): bool
    {
        foreach ( $this->deletedSingleDocumentIds[$procedureId] as $singleDocumentToDeleteId) {
            if ($singleDocumentToDeleteId === $singleDocument->getId()) {
                return true;
            }
        }

        return false;
    }

    private function handleCategoryParagraph(ElementsInterface $element, string $procedureId, ?CustomerInterface $customer): array
    {
        $planningDocuments = [];

        if ([] !== $this->paragraphService->getParaDocumentObjectList($procedureId, $element->getId())) {
            $planningDocuments[] = $this->createLinkToParaDoc(
                $element->getTitle(),
                $element->getTitle(),
                $procedureId,
                $element->getId(),
                $customer
            );
        }

        if ('' === $element->getFile()) {
            return $planningDocuments;
        }

        $planningDocuments[] = $this->createLinkForSingleDoc(
            $element->getTitle(),
            $this->fileService->getFileInfoFromFileString($element->getFile()),
            $procedureId,
            $customer
        );


        return $planningDocuments;
    }

    private function createLinkForSingleDoc(
        string $categoryName,
        FileInfoInterface $fileInfo,
        string $procedureId,
        ?CustomerInterface $customer,
    ): MetadatenAnlageType {
        return $this->createMetadatenAnlageType(
            $categoryName,
            $fileInfo->getFileName(),
            $fileInfo->getContentType(),
            $this->customerUrlGenerator->generate(
                $customer,
                'core_file_procedure',
                ['procedureId' => $procedureId, 'hash' => $fileInfo->getHash()]
            )
        );
    }

    private function createLinkToParaDoc(
        string $categoryName,
        string $fileName,
        string $procedureId,
        string $elementId,
        ?CustomerInterface $customer
    ): MetadatenAnlageType {
        return $this->createMetadatenAnlageType(
            $categoryName,
            $fileName,
            'text/html',
            $this->customerUrlGenerator->generate(
                $customer,
                'DemosPlan_public_plandocument_paragraph',
                ['procedure' => $procedureId, 'elementId' => $elementId]
            )
        );
    }

    private function createMetadatenAnlageType(
        string $categoryName,
        string $fileName,
        string $contentType,
        string $fileUrl
    ): MetadatenAnlageType {
        $codeXBauMimeContentType = new CodeXBauMimeTypeType();
        $codeXBauMimeContentType->setCode($contentType);
        $codeXBauMimeContentType->setListURI('');
        $codeXBauMimeContentType->setListVersionID('');

        $link = new AnhangOderVerlinkungType();
        $link->setUriVerlinkung($fileUrl);

        $codeVerfahrensUnterlageType = new CodeVerfahrensunterlagetypType();
        $codeVerfahrensUnterlageType->setName($categoryName);
        $codeVerfahrensUnterlageType->setListVersionID('');
        $codeVerfahrensUnterlageType->setCode('');

        $metadatenAnlageType = new MetadatenAnlageType();
        $metadatenAnlageType->setBezeichnung($fileName);
        $metadatenAnlageType->setMimeType($codeXBauMimeContentType);
        $metadatenAnlageType->setAnhangOderVerlinkung($link);
        $metadatenAnlageType->setAnlageart($codeVerfahrensUnterlageType);

        return $metadatenAnlageType;
    }
}
