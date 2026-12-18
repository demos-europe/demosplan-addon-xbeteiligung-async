<?php

declare(strict_types=1);

/**
 * This file is part of the package demosplan.
 *
 * (c) 2010-present DEMOS plan GmbH, for more information see the license file.
 *
 * All rights reserved
 */

namespace DemosEurope\DemosplanAddon\XBeteiligung\Tests\Logic;

use DemosEurope\DemosplanAddon\Contracts\Entities\CustomerInterface;
use DemosEurope\DemosplanAddon\Contracts\Entities\ElementsInterface;
use DemosEurope\DemosplanAddon\Contracts\Entities\ProcedureInterface;
use DemosEurope\DemosplanAddon\Contracts\Entities\SingleDocumentInterface;
use DemosEurope\DemosplanAddon\Contracts\FileServiceInterface;
use DemosEurope\DemosplanAddon\Contracts\Services\CustomerUrlGeneratorInterface;
use DemosEurope\DemosplanAddon\Contracts\Services\ParagraphServiceInterface;
use DemosEurope\DemosplanAddon\Contracts\ValueObject\FileInfoInterface;
use DemosEurope\DemosplanAddon\XBeteiligung\Logic\PlanningDocumentsLinkCreator;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PlanningDocumentsLinkCreatorTest extends TestCase
{
    private CustomerUrlGeneratorInterface|MockObject $customerUrlGenerator;
    private ParagraphServiceInterface|MockObject $paragraphService;
    private CustomerInterface|MockObject $customer;

    protected function setUp(): void
    {
        $this->customerUrlGenerator = $this->createMock(CustomerUrlGeneratorInterface::class);
        $this->paragraphService = $this->createMock(ParagraphServiceInterface::class);
        $this->customer = $this->createMock(CustomerInterface::class);
    }

    public function testFileLinkIsGeneratedForCustomerOfProcedure(): void
    {
        $fileInfo = $this->createMock(FileInfoWithGetters::class);
        $fileInfo->method('getHash')->willReturn('hash-1');
        $fileInfo->method('getFileName')->willReturn('plan.pdf');
        $fileInfo->method('getContentType')->willReturn('application/pdf');
        $fileService = $this->createMock(FileServiceWithFileInfo::class);
        $fileService->method('getFileInfoFromFileString')->willReturn($fileInfo);

        $singleDocument = $this->createMock(SingleDocumentInterface::class);
        $singleDocument->method('getDocument')->willReturn('plan.pdf:file-id');
        $singleDocument->method('getVisible')->willReturn(true);
        $element = $this->createElement(ElementsInterface::ELEMENT_CATEGORIES['file']);
        $element->method('getDocuments')->willReturn(new ArrayCollection([$singleDocument]));

        $this->customerUrlGenerator->expects(self::once())
            ->method('generate')
            ->with($this->customer, 'core_file_procedure', ['procedureId' => 'proc-1', 'hash' => 'hash-1'])
            ->willReturn('https://customer.example/file');

        $documents = $this->createSut($fileService)->getPlanningDocuments($this->createProcedure($element));

        self::assertCount(1, $documents);
        self::assertSame(
            'https://customer.example/file',
            $documents[0]->getAnhangOderVerlinkung()->getUriVerlinkung()
        );
    }

    public function testParagraphLinkIsGeneratedForCustomerOfProcedure(): void
    {
        $this->paragraphService->method('getParaDocumentObjectList')->willReturn([new \stdClass()]);
        $element = $this->createElement(ElementsInterface::ELEMENT_CATEGORIES['paragraph']);
        $element->method('getId')->willReturn('element-1');
        $element->method('getFile')->willReturn('');

        $this->customerUrlGenerator->expects(self::once())
            ->method('generate')
            ->with(
                $this->customer,
                'DemosPlan_public_plandocument_paragraph',
                ['procedure' => 'proc-1', 'elementId' => 'element-1']
            )
            ->willReturn('https://customer.example/paragraph');

        $documents = $this->createSut($this->createMock(FileServiceInterface::class))
            ->getPlanningDocuments($this->createProcedure($element));

        self::assertCount(1, $documents);
        self::assertSame(
            'https://customer.example/paragraph',
            $documents[0]->getAnhangOderVerlinkung()->getUriVerlinkung()
        );
    }

    public function testNoParagraphLinkIsGeneratedForCategoryWithoutParagraphs(): void
    {
        $this->paragraphService->method('getParaDocumentObjectList')->willReturn([]);
        $element = $this->createElement(ElementsInterface::ELEMENT_CATEGORIES['paragraph']);
        $element->method('getId')->willReturn('element-1');
        $element->method('getFile')->willReturn('');

        $documents = $this->createSut($this->createFileService())
            ->getPlanningDocuments($this->createProcedure($element));

        self::assertNull($documents);
    }

    public function testOnlyTheFileIsSentForParagraphCategoryWithoutParagraphs(): void
    {
        $this->paragraphService->method('getParaDocumentObjectList')->willReturn([]);
        $element = $this->createElement(ElementsInterface::ELEMENT_CATEGORIES['paragraph']);
        $element->method('getId')->willReturn('element-1');
        $element->method('getFile')->willReturn('attachment.pdf');

        $documents = $this->createSut($this->createFileService())
            ->getPlanningDocuments($this->createProcedure($element));

        self::assertCount(1, $documents);
        self::assertSame('attachment.pdf', $documents[0]->getBezeichnung());
    }

    public function testDocumentsOfAllEnabledFileCategoriesAreIncluded(): void
    {
        $documents = $this->createSut($this->createFileService())->getPlanningDocuments($this->createProcedure(
            $this->createFileElement('Begruendung', ['a.pdf', 'b.pdf']),
            $this->createFileElement('Gutachten', ['c.pdf']),
            $this->createFileElement('Leer', []),
        ));

        self::assertSame(['a.pdf', 'b.pdf', 'c.pdf'], array_map(static fn ($d) => $d->getBezeichnung(), $documents));
    }

    public function testNewDocumentIsListedOnceUnderItsOwnCategory(): void
    {
        $first = $this->createFileElement('Begruendung', []);
        $second = $this->createFileElement('Gutachten', []);
        $first->method('getId')->willReturn('element-1');
        $second->method('getId')->willReturn('element-2');
        $newDocument = $this->createMock(SingleDocumentInterface::class);
        $newDocument->method('getDocument')->willReturn('new.pdf');
        $newDocument->method('getElement')->willReturn($second);

        $sut = $this->createSut($this->createFileService());
        $sut->addNewSingleDocument('proc-1', $newDocument);
        $documents = $sut->getPlanningDocuments($this->createProcedure($first, $second));

        self::assertCount(1, $documents);
        self::assertSame('Gutachten', $documents[0]->getAnlageart()->getName());
    }

    public function testNewDocumentIsListedOnceWhenTheCategoryAlreadyContainsIt(): void
    {
        $element = $this->createFileElement('Gutachten', ['existing.pdf', 'new.pdf']);
        $element->method('getId')->willReturn('element-1');
        $newDocument = $this->createMock(SingleDocumentInterface::class);
        $newDocument->method('getId')->willReturn('id-new.pdf');
        $newDocument->method('getDocument')->willReturn('new.pdf');
        $newDocument->method('getElement')->willReturn($element);

        $sut = $this->createSut($this->createFileService());
        $sut->addNewSingleDocument('proc-1', $newDocument);
        $documents = $sut->getPlanningDocuments($this->createProcedure($element));

        self::assertEqualsCanonicalizing(
            ['existing.pdf', 'new.pdf'],
            array_map(static fn ($d) => $d->getBezeichnung(), $documents)
        );
    }

    public function testCategoryRestrictedToInstitutionsIsNotSent(): void
    {
        $documents = $this->createSut($this->createFileService())->getPlanningDocuments($this->createProcedure(
            $this->createFileElement('Public', ['a.pdf']),
            $this->createFileElement('Restricted', ['b.pdf'], null, 2),
        ));

        self::assertSame(['a.pdf'], array_map(static fn ($d) => $d->getBezeichnung(), $documents));
    }

    public function testCategoryWithInstitutionPermissionIsNotSent(): void
    {
        $documents = $this->createSut($this->createFileService())->getPlanningDocuments($this->createProcedure(
            $this->createFileElement('Institutions', ['a.pdf'], 'feature_admin_element_invitable_institution_access'),
        ));

        self::assertNull($documents);
    }

    public function testCategoryWithPublicPermissionIsSent(): void
    {
        $documents = $this->createSut($this->createFileService())->getPlanningDocuments($this->createProcedure(
            $this->createFileElement('Public', ['a.pdf'], 'feature_admin_element_public_access'),
        ));

        self::assertCount(1, $documents);
    }

    public function testParagraphCategoryRestrictedToInstitutionsIsNotSent(): void
    {
        $this->paragraphService->method('getParaDocumentObjectList')->willReturn([new \stdClass()]);
        $this->customerUrlGenerator->method('generate')->willReturn('https://customer.example/paragraph');
        $element = $this->createElement(ElementsInterface::ELEMENT_CATEGORIES['paragraph'], 'Chapters', null, 1);
        $element->method('getFile')->willReturn('attachment.pdf');

        $documents = $this->createSut($this->createFileService())->getPlanningDocuments($this->createProcedure($element));

        self::assertNull($documents);
    }

    public function testNewDocumentInRestrictedCategoryIsNotSent(): void
    {
        $element = $this->createFileElement('Restricted', [], null, 1);
        $element->method('getId')->willReturn('element-1');
        $newDocument = $this->createMock(SingleDocumentInterface::class);
        $newDocument->method('getId')->willReturn('id-new.pdf');
        $newDocument->method('getDocument')->willReturn('new.pdf');
        $newDocument->method('getElement')->willReturn($element);

        $sut = $this->createSut($this->createFileService());
        $sut->addNewSingleDocument('proc-1', $newDocument);

        self::assertNull($sut->getPlanningDocuments($this->createProcedure($element)));
    }

    public function testInstitutionsAreNotLoadedForCategoriesThatAreNeverSent(): void
    {
        $element = $this->createMock(ElementsInterface::class);
        $element->method('getEnabled')->willReturn(true);
        $element->method('getCategory')->willReturn(ElementsInterface::ELEMENT_CATEGORIES['map']);
        $element->expects(self::never())->method('getOrganisations');

        $documents = $this->createSut($this->createFileService())->getPlanningDocuments($this->createProcedure($element));

        self::assertNull($documents);
    }

    public function testLinksOfAllEnabledParagraphCategoriesAreIncluded(): void
    {
        $this->paragraphService->method('getParaDocumentObjectList')->willReturn([new \stdClass()]);
        $elements = [];
        foreach (['p1', 'p2'] as $id) {
            $element = $this->createElement(ElementsInterface::ELEMENT_CATEGORIES['paragraph']);
            $element->method('getId')->willReturn($id);
            $element->method('getFile')->willReturn('');
            $elements[] = $element;
        }

        $documents = $this->createSut($this->createMock(FileServiceInterface::class))
            ->getPlanningDocuments($this->createProcedure(...$elements));

        self::assertCount(2, $documents);
    }

    private function createFileService(): FileServiceInterface|MockObject
    {
        $fileService = $this->createMock(FileServiceWithFileInfo::class);
        $fileService->method('getFileInfoFromFileString')->willReturnCallback(function (string $name) {
            $info = $this->createMock(FileInfoWithGetters::class);
            $info->method('getHash')->willReturn('hash-'.$name);
            $info->method('getFileName')->willReturn($name);
            $info->method('getContentType')->willReturn('application/pdf');

            return $info;
        });

        return $fileService;
    }

    /** @param string[] $documentNames */
    private function createFileElement(
        string $title,
        array $documentNames,
        ?string $permission = null,
        int $organisationCount = 0
    ): ElementsInterface|MockObject {
        $documents = array_map(function (string $name) {
            $document = $this->createMock(SingleDocumentInterface::class);
            $document->method('getDocument')->willReturn($name);
            $document->method('getVisible')->willReturn(true);
            $document->method('getId')->willReturn('id-'.$name);

            return $document;
        }, $documentNames);
        $element = $this->createElement(
            ElementsInterface::ELEMENT_CATEGORIES['file'],
            $title,
            $permission,
            $organisationCount
        );
        $element->method('getDocuments')->willReturn(new ArrayCollection($documents));

        return $element;
    }

    private function createSut(FileServiceInterface $fileService): PlanningDocumentsLinkCreator
    {
        return new PlanningDocumentsLinkCreator($fileService, $this->customerUrlGenerator, $this->paragraphService);
    }

    private function createElement(
        string $category,
        string $title = 'Title',
        ?string $permission = null,
        int $organisationCount = 0
    ): ElementsInterface|MockObject {
        $element = $this->createMock(ElementsInterface::class);
        $element->method('getEnabled')->willReturn(true);
        $element->method('getCategory')->willReturn($category);
        $element->method('getTitle')->willReturn($title);
        $element->method('getOrganisations')->willReturn(
            new ArrayCollection(array_fill(0, $organisationCount, new \stdClass()))
        );
        $element->method('hasPermission')->willReturnCallback(
            static fn (?string $needed): bool => null === $permission || $needed === $permission
        );

        return $element;
    }

    private function createProcedure(ElementsInterface ...$elements): ProcedureInterface|MockObject
    {
        $procedure = $this->createMock(ProcedureInterface::class);
        $procedure->method('getId')->willReturn('proc-1');
        $procedure->method('getCustomer')->willReturn($this->customer);
        $procedure->method('getElements')->willReturn(new ArrayCollection($elements));

        return $procedure;
    }
}

/**
 * The SDK only documents these methods with @method tags, which PHPUnit cannot configure.
 */
interface FileServiceWithFileInfo extends FileServiceInterface
{
    public function getFileInfoFromFileString(string $fileString): FileInfoInterface;
}

interface FileInfoWithGetters extends FileInfoInterface
{
    public function getHash(): string;

    public function getFileName(): string;

    public function getContentType(): string;
}
