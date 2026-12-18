# Changelog

## UNRELEASED

## v0.85 (2026-12-18)
- **refactor DPLAN-15761**: BREAKING: portal phase select uses `modelValue`/`update:modelValue` (vue 3 migration); requires demosplan-ui with the updated DpMultiselect (demosplan-ui#1662) and the corresponding core changes (demosplan-core#7236)

## v0.84 (2026-12-15)
- **fix**: outgoing messages without a drawn territory no longer have an empty Geltungsbereich: the location point ("Ortsbezug in der Karte") is sent as small square; if there is none and a WMS url is sent, the map extent of the procedure is sent as rectangle. Raumordnung and Planfeststellung messages use the same rule

## v0.83 (2026-12-14)
- **fix DPLAN-18755**: outgoing procedure messages now include the planning documents of all enabled file and paragraph categories; before, only the last category of each type was sent. A newly uploaded document is listed only under its own category. A link to a paragraph category is only sent if the category has paragraphs
- **fix ado-59375**: categories restricted to certain institutions are no longer sent to K3, so they cannot become visible to the public; restricting or releasing a category sends an update message

## v0.82 (2026-11-27)
- **feat DPLAN-18448**: planId field in the procedure settings; changing it sends an update message to K3; the beteiligungsID is now the procedure id. Requires the core support for saving the fields of the extra fields hook on the procedure settings page

## v0.81 (2026-11-18)
- fix ado-56359: links in outgoing messages (procedure URL, planning documents, statement detail) now point to the host of the procedure's customer instead of `localhost` when the message is created by the worker; requires demosplan-addon with `CustomerUrlGeneratorInterface`

## v0.80 (2026-10-05)
- **feat DPLAN-18209**: Update XBeteiligung standard from 1.2 to 1.2.1
  - Namespace changes from `xbeteiligung/12` to `xbeteiligung/1/2/1` for incoming and outgoing messages (hard switch, 1.2 messages are no longer processed)
  - Regenerate schema classes and JMS metadata from the 1.2.1 XSDs (`xlink.xsd`/`xml.xsd` replaced by `xlinks.xsd`)
  - Outgoing 0301/0302 now include `beteiligungOeffentlichkeit` and `beteiligungTOEB`, like Kommunal and Planfeststellung; `verfahrensteilschrittRaumordnung` is resolved via `ProcedurePhaseCodeDetector`
  - 0701: `abwaegungsvorschlag` is now wrapped in the new `Abwaegungsvorschlag` type (`empfehlung`)
## v0.79 (2026-09-25)
- bump demosplan-addon version from to v0.81

## v0.78 (2026-09-25)
- bump demosplan-addon version from to v0.82

## v0.77 (2026-08-27)
**Fix XBeteiligung XSD validation for procedure name and description**
- Sanitize `planname` and `beschreibungPlanungsanlass` via `Din91379TextSanitizerService` in `XBeteiligungService`, so characters outside the XÖV String.Latin set (e.g. en-dash U+2013) no longer cause outgoing messages to be rejected by the schema
- The sanitizer was already applied to statement fields; this extends it to the procedure-level fields

## v0.76 (2026-08-10)
- **feat DPLAN-18237**: Resolve incoming 0401/0402 Verfahrensschritt codes against the Mandanten-Admin-configured `XBeteiligungPhaseDefinitionCodeMapping` instead of always resetting the procedure to the Konfiguration phase
  - Add `ProcedurePhaseDefinitionCodeResolver` to look up the mapped `ProcedurePhaseDefinition` for a code, scoped by the procedure's customer and audience
  - Falls back to `findInitialDefinition` (Konfiguration) when no code was sent, no mapping matches, or the mapping is ambiguous (logged as a warning)
  - The existing "0402 with unchanged phase code doesn't touch the phase" gate is unchanged

## v0.75 (2026-07-23)
- **feat DPLAN-18120**: Add DCAT-AP-PLU code mapping to `XBeteiligungPhaseDefinitionCode`
  - Rename it to `XBeteiligungPhaseDefinitionCodeMapping` (field `code` → nullable `xBeteiligungStandardCode`)
  - Add a required `dcatApPluStandardCode` relationship to a new read-only `XBeteiligungDcatApPluStandardCode` lookup entity
  - Seed the 7 fixed DCAT-AP-PLU codes with a `sortOrder` matching the ticket's codelist; the resource type sorts by it by default so the FE dropdown doesn't need to hardcode an order
  - Default existing rows to "unknown"
  - Backfill a mapping row (no XBeteiligung code, DCAT "unknown") for every procedure phase definition that doesn't have one yet
  - Disable DELETE on the `XBeteiligungPhaseDefinitionCodeMapping` resource type
  - Send the configured DCAT-AP-PLU code to K3 as the phase's `<code>` instead of the hardcoded `ProcedurePhaseMapping` value, unless it's still "unknown" — then fall back to the hardcoded mapping, and to "unknown" itself if that has no entry either (replacing the old `0815` placeholder)
  - FE: Add a dropdown for the DCAT-AP-PLU phase in the phase create form (required field)
  - FE: Add DCAT-AP-PLU phase column in the phase list table, make value editable
  - FE: Rewrite DELETE request to PATCH

## v0.74 (2026-06-30)
- **feat DPLAN-18064**: Add `XBeteiligungPhaseDefinitionCodeSubscriber` to automatically delete `XBeteiligungPhaseDefinitionCode` mappings when their linked `ProcedurePhaseDefinition` is soft-deleted

## v0.73 (2026-06-12)
- **feat DPLAN-17527**: Use the new prop for invalid input styling in DpInput

## v0.72 (2026-06-02)
- **fix**: Return new procedure messages from `GET /api/new/procedure_message/ids` ordered by `createdDate` ascending. Previously `findBy` was called without an order, so rows came back in (random UUID) primary-key order, allowing K3 to fetch and process a later `0402` update before its preceding `0401` init for the same plan
- **feat DPLAN-17455**: Resolve the procedure for a `KommunalAktualisieren.0402` via the mandatory `planID` when the message omits the (XSD-optional) `beteiligungsID` — first through the cockpit phase mapping, then through the `planID` stored on the procedure (`xtaPlanId`). Blank `beteiligungsID` values are guarded against and ids are trimmed. The 0422 NOK now carries the resolved procedure's id as `beteiligungsID`, falling back to the message value
- **fix DPLAN-17857**: Correct XBeteiligung standard version in message header from `1.3` to `1.2`; introduce `XBeteiligungService::STANDARD_VERSION` constant to replace the magic string

## v0.71 (2026-05-26)
**Integrate ProcedurePhaseDefinition into XBeteiligung phase handling (DPLAN-16767)**
- Remove `ProcedurePhaseKey` enum and the legacy phase-key lookup layer; `ProcedurePhaseMapping` is now keyed by `ProcedurePhaseDefinition.name` (Klarname)
- Resolve outgoing K3 phase code/name from the procedure's `PhaseDefinition` directly in `XBeteiligungService` (Kommunal/Raumordnung/Planfeststellung), removing the intermediate phase-key string passing
- On incoming cockpit messages (`KommunalInitiieren.0401`, `KommunalAktualisieren.0402`), set the procedure to the customer's initial Konfiguration phase via `ProcedurePhaseDefinitionServiceInterface::findInitialDefinition` instead of mapping the incoming XBeteiligung code to a specific phase definition; unchanged codes still skip the setter via the existing `hasXxxPhaseChanged` gate
- Replace phase-key string passing with boolean change detection in `ProcedurePhaseData`
- Add `XBeteiligungPhaseDefinitionCode` entity + repository + EDT JSON:API resource type + migration `Version20260424120741` for mandant-admin-configurable phase-code mapping per `ProcedurePhaseDefinition` (DPLAN-16767 prep). Not yet consumed by message building — outgoing K3 still uses the hardcoded `ProcedurePhaseMapping`
- Add admin UI to create, edit, and delete XBeteiligung phase codes on procedure phase definitions, with uniqueness validation.

## v0.70 (2026-05-21)
- **chore DPLAN-17129**: Align composer dependencies with core's Doctrine ORM v3 upgrade
    - Widen `demos-europe/demosplan-addon` constraint from `^v0.67` to `^0.71`
    - Add explicit pins: `doctrine/orm: ^3.3`, `doctrine/dbal: ^3`, `doctrine/persistence: ^2.0 || ^3.0`
    - `doctrine/orm` pin is required because no transitive constraint demands v3 — without it, Composer can resolve orm to v2.x, producing a mixed-major vendor tree that crashes at install with "The $reportFieldsWhereDeclared argument is no longer supported"
    - `doctrine/dbal: ^3` blocks a transitive escalation to DBAL v4 triggered by carbon-doctrine-types 3.2.0; forces a downgrade of carbon-doctrine-types to 2.1.0
    - Resolved versions now match core: orm 3.6.6, dbal 3.10.5, persistence 3.4.4, edt-* 0.28.0
    - No addon source changes needed — entities are already PHP 8 attribute-mapped, repos already use `getEntityManager()`, listener uses per-event class (`OnFlushEventArgs`)

## v0.69-rc3 (2026-05-12)

**Hardcode K3 phase mapping and force Konfiguration on cockpit-init (DPLAN-16767)**
- Reintroduce hardcoded `ProcedurePhaseMapping`, now keyed by `ProcedurePhaseDefinition.name` (Klarname) instead of phase keys, and use it in `XBeteiligungService` for the outgoing K3 direction
- Remove the seed migration `Version20260505080140` and the now-obsolete `XBeteiligungPhaseDefinitionResolver`; the `xbeteiligung_phase_definition_code` table is no longer consulted for K3 message building
- On incoming cockpit messages (0401 init, 0402 update), set the procedure to the customer's initial Konfiguration phase via `ProcedurePhaseDefinitionServiceInterface::findInitialDefinition` instead of mapping the incoming code onto a specific phase definition; unchanged codes still skip the setter via the existing `hasXxxPhaseChanged` gate

**Add admin UI for managing XBeteiligung phase codes per procedure phase definition**
- Render code input in the procedure phase create form via addon hook
- Add code column with inline edit/delete to the procedure phase admin table (table owned by core, cell provided by addon)
- Validate uniqueness of phase codes

## v0.69-rc2 (2026-05-05)

**Seed XBeteiligung phase codes from historical mapping (DPLAN-16767)**
- Add data migration that seeds `xbeteiligung_phase_definition_code` for all existing procedure phase definitions of diplanbau, diplanrog and diplanfest based on the historical `ProcedurePhaseMapping`
- Phases without a historical code mapping (e.g. Einsichtnahme, Scoping) receive the placeholder code `0815`

## v0.69-rc1 (2026-04-29)

**Make XBeteiligung phase codes configurable per procedure phase definition (DPLAN-16767)**
- Add `XBeteiligungPhaseDefinitionCode` entity linking procedure phase definitions to XBeteiligung phase codes
- Add `XBeteiligungPhaseDefinitionResolver` service to resolve phase codes via the new entity
- Add EDT JSON:API resource type for `XBeteiligungPhaseDefinitionCode` to allow management via API
- Remove hardcoded `ProcedurePhaseMapping`/`ProcedurePhaseKey` layer in favor of the new configurable mapping
- Replace phase key string passing with boolean change detection in `ProcedurePhaseData`

## v0.68 (2026-04-15)

**Fix ValueError for unknown procedure phase keys in XBeteiligung messages (DPLAN-16867)**
- Replace `ProcedurePhaseKey::from()` with `::tryFrom()` in `XBeteiligungService` to avoid `ValueError` for project-specific phase keys not defined in the enum (e.g. `einsichtnahme`, `scoping`)
- `ProcedurePhaseMapping::getPhaseCode/getPhaseName` now accept nullable `ProcedurePhaseKey` and return `null` for unknown phases, falling back to the existing placeholder code

## v0.67 (2026-03-27)
- Add the possibility to create procedures as a orga with a Fachbezug

## v0.66 (2026-03-03)
- Backmerge v0.60.2

## v0.65 (2026-03-03)

**Fix null BeteiligungsID causing MissingIdentifierField error in KommunalAktualisieren (0402) (ADO-51485)**
- Guard against null `BeteiligungsID` before calling `getProcedure()` in `KommunaleProcedureUpdater::findProcedureToUpdate()`
- Previously, when only `BeteiligungTOEB` was present (no `BeteiligungOeffentlichkeit`), Doctrine threw a `MissingIdentifierField` exception instead of falling through to the TOEB lookup

## v0.64 (2026-02-24)

**Fix Geltungsbereich CRS in outgoing XBeteiligung messages (DPLAN-17434)**
- Fix outgoing KommunalInitiieren/KommunalAktualisieren messages sending Geltungsbereich in EPSG:3857 instead of WGS84 as required by GeoJSON RFC 7946 and the XBeteiligung standard
- Also fix legacy bare Polygon territory format (confirmed via DB snapshot diplanbau_develop_2025_10_08) — also stored in EPSG:3857, now correctly converted to WGS84
- Use `MapProjectionConverterInterface` for the EPSG:3857 → WGS84 conversion instead of direct `proj4php` calls
- Fix misleading comment in `XBeteiligungMapService::setMapData()` that claimed both WGS84 and EPSG:3857 geometries were stored (only EPSG:3857 is stored for frontend map display)
- Fix pre-existing test issues: convert `@dataProvider` annotations to `#[DataProvider]` attributes for PHPUnit 12 compatibility, fix timezone issue in `StatementCreatorTest`

## v0.63 (2026-02-24)
- bump demosplan-addon version from v0.65 to v0.67

**Implement file tracking and replacement for 402 Anlagen (DPLAN-17308)**
- Add `XBeteiligungFileMapping` entity to track the relationship between XML `dokumentId` and demosplan File/SingleDocument records
- Add `XBeteiligungFileMappingRepository` with `findByXmlFileIdAndProcedure` and `save` methods
- Add database migration to create `xbeteiligung_file_mapping` table with unique constraint on `(xml_file_id, procedure_id)`
- Enable attachment processing in 402 (KOMMUNAL_AKTUALISIEREN) messages in `KommunaleProcedureUpdater`
- When a 402 message includes an Anlage with a known `dokumentId`, the existing file and SingleDocument are updated instead of creating duplicates; the old file is deleted after replacement
- Element category (AnlageArt) is respected during replacement — the SingleDocument is moved to the new category if it has changed
- Track file mappings in 401 (KOMMUNAL_ERSTELLEN) handler so subsequent 402 updates can find and replace existing attachments
- Add `XBeteiligungAttachmentException` for propagating attachment failures as NOK responses with a descriptive German error message

## v0.62 (2026-02-19)
- merge changes from 0.60.1

## v0.61 (2026-02-17)
**Fix test failures (DPLAN-17308)**
- Update test mocks after PhaseBuilder refactoring

**Fix TOEB anlagen deserialization (DPLAN-17345)**
- Fix JMS Serializer metadata configuration for BeteiligungKommunalTOEBType anlagen property
- Comment out namespace specification in xml_list to match working Oeffentlichkeit configuration
- TOEB attachments now properly deserialize from incoming 401 messages

## v0.60.2 (2026-03-03)
- Tags need to be strings in Xmessage

## v0.60.1 (2026-02-19)
- allow verfasser name to be id

## v0.60 (2026-02-11)
**Fix durchgang value for private person statements (DPLAN-17248)**
- Fix bug where durchgang (iteration number) was always set from institution phase
- Now correctly uses public participation phase iteration for private person statements
- Institution statements continue to use institution phase iteration

## v0.59 (2026-02-11)
**Add demo cockpit environment mapping (DPLAN-17135)**
- Add federal state code '97' mapping to 'demo' subdomain for demo.cockpit environment support

## v0.58 (2026-02-10)
**Implemented Verfahrensschritt and Verfahrensteilschritt creation and update**
- Added XBeteiligungProcedurePhaseCockpit entity to store external procedure IDs and phase codes from XBeteiligung integration. 
- Implemented detection of Verfahrensschritt and Verfahrensteilschritt from incoming XBeteiligung messages. 
- The detected phase code is now automatically included in STN messages when creating procedures.

## v0.57 (2026-02-10)
**Implement Procedure Phase Mapping System (DPLAN-17231)**
- Add comprehensive ProcedurePhaseMapping service with hard-coded mappings for K3 integration
- Create ParticipationType enum to distinguish between public and institution participation
- Create ProcedurePhaseKey enum with all supported procedure phase identifiers
- Define complete phase code and name mappings for all procedure types:
  - Kommunal (Bauleitplanung): institution and public participation phases
  - Raumordnung: institution and public participation phases
  - Planfeststellung: institution and public participation phases
- Integrate phase mapping into XBeteiligungService for consistent phase data in outgoing messages
- Add comprehensive documentation of complete phase mapping structure

**Enable 0402 Procedure Update (DPLAN-15682)**
- Enable handling of KOMMUNAL_AKTUALISIEREN (0402) messages for procedure updates
- Update procedure name and external name from incoming messages
- Update procedure description from Planungsanlass
- Update map data (territory, bounding box, map extent) from Geltungsbereich
- Update existing "Planzeichnung" GIS overlay (URL and layers) or create new one if missing
- Procedure phases are intentionally NOT updated to preserve manual changes made by users between 401 and 402 messages
- Transaction handling with automatic rollback on error
- Return OK (412) or NOK (422) response messages with proper error details
- Add comprehensive test coverage for procedure update functionality
- Note: Document updates will be implemented in DPLAN-17308

**XBeteiligung Standard v1.2 Update (DPLAN-17309)**
- Update XBeteiligung XSD schemas to latest v1.2 release
- Add verfahrensteilschritt field to additional procedure types:
  - `verfahrensteilschrittKommunal` in BeteiligungKommunalTOEBType and BeteiligungKommunalOeffentlichkeitType
  - `verfahrensteilschrittPlanfeststellung` in BeteiligungPlanfeststellungTOEBType and BeteiligungPlanfeststellungOeffentlichkeitType
  - `verfahrensteilschrittRaumordnung` in BeteiligungRaumordnungType
- Add `durchgang` field to BeteiligungKommunalType and BeteiligungPlanfeststellungType
- Regenerate PHP classes and metadata from updated XSD files
- Remove duplicate metadata sections from base schema files (BehoerdeTypeType, IdentifikationNachrichtTypeType, NachrichtenkopfG2GTypeType, KommunikationTypeType)

## v0.56 (2026-01-26)
- bump demosplan-addon version from v0.64 to v0.65
- Add XBeteiligungAttachmentService to process and save file attachments from XBeteiligung messages (DPLAN-15843)
  - Process base64-encoded documents from XML messages
  - Validate attachments (filename, content, encoding)
  - Create/find document categories and SingleDocument entries
  - Integrate into procedure creation workflow

## v0.55 (2026-01-02)
- require demos-europe/demosplan-addon version ^0.64

## v0.54 (2025-11-10)
- fix organization validation to check for procedure creation permissions in the correct customer context (DPLAN-16969)

## v0.53 (2025-11-07)
- fix XSD validation for missing vorname/familienname in verfasser data (DPP-560)

## v0.52 (2025-11-06)
- fix duplicate name in xbeteiligung message

## v0.51 (2025-11-04)
- fix statement text 500 character limit in cockpit transmission (DPLAN-16941)
- add comprehensive DIN SPEC 91379 datatypeC text sanitization for XBeteiligung statement messages to ensure character set compliance (DPLAN-16940)
  - implement Din91379TextSanitizerService with character replacement patterns for smart quotes, mathematical symbols, and prohibited Unicode scripts
  - sanitize statement text, recommendation, and consideration fields before XML transmission
  - add proper warning logs for character replacements to aid debugging

## v0.50 (2025-10-30)
- fix geodata transmission to K3 portal by using BPlan layer instead of base layer for flaechenabgrenzungUrl (ADO-45461)

## v0.49 (2025-10-30)
- ensure XBeteiligung messages use current phase data, not stale enriched fields

## v0.48 (2025-10-28)
- fix function call on null in VerfasserBuilder causing that created statements from users
with role Institution Koordination with missing user address are not send to cockpit

## v0.47 (2025-10-21)
- Add support for oaf format for Gis layer

## v0.46 (2025-10-16)
- Fixed maps displaying polygons by not storing the original coordinate
- Add test cockpit environment mappings (AGS codes 94-97) to XBeteiligungCustomerMappingService
- Update develop environment mapping description for AGS code 98
- Disable procedure phase update
- Fix ProcedureMessage requestCount parameter type from bool to int
- Standardize license headers and strict types across codebase (105 PHP files)

## v0.45 (2025-10-08)
- Add support for AGS codes 98 and 99 in customer mapping for test environments

## v0.44 (2025-10-07)
**Message Processing Architecture Refactoring (DPLAN-16438)**
- Refactor XBeteiligung message processing to eliminate code duplication
- Create generic message handlers to replace duplicated logic
- Extract reusable services following Single Responsibility Principle

## v0.43 (2025-10-07)
**Configurable Procedure Step Codes**
- Add configurable verfahrensschrittCode and verfahrensteilschrittCode parameters
- Replace hardcoded '0815' codes with configurable values, fallback to '0815' if empty

## v0.42 (2025-10-07)
**Fix Routing Key Customer Mapping (DPLAN-16438)**
- Fix incorrect customer mapping using receiver AGS instead of sender AGS from routing key
- Remove obsolete XBeteiligungRoutingService and test environment specific code
- Update federal state code extraction to use receiver AGS for correct customer resolution

## v0.41 (2025-10-06)
**Error Code List Fix for NOK Messages (DPLAN-16732)**
- Fix incorrect error type (Fehlerart) codes in NOK messages according to XBeteiligung XSD schema
- Update error codes from invalid values (0200, 0300) to correct XSD-compliant value '3000' (Fehler)
- Add proper listURI and listVersionID attributes to CodeFehlerartType in error responses

## v0.40 (2025-10-06)
**GIS Layer Management Improvements**
- Consolidate multiple GIS layers into single "Planzeichnung" overlay for better map organization
- Change XBeteiligungGisLayerManager to create one overlay containing all layers as comma-separated string instead of individual overlays per layer
- Update comprehensive test suite to reflect single layer creation pattern

## v0.39 (2025-10-06)
**Customer Mapping and Routing Configuration (DPLAN-16733)**
- Add support for AGS codes 98 and 99 in customer mapping for test environments
- Replace hardcoded XÖEV address prefixes with dynamic project-specific prefixes
- Update routing key builder to use project-specific prefixes (bdp/rog/pfv) based on procedure type

## v0.38 (2025-10-06)
**Statement Message Factory Refactoring (DPLAN-15365)**
- Extract phase handling logic to new `PhaseBuilder` class with project-specific phase type detection
- Extract statement author (Verfasser) creation to new `VerfasserBuilder` class with improved personal data handling
- Refactor `StatementMessageFactory` by extracting complex logic into specialized builder classes
- Improve statement text processing by properly handling HTML content (replace line breaks with spaces before stripping tags)
- Add comprehensive unit tests for PhaseBuilder and VerfasserBuilder components
- Remove unused methods from StatementAction value object to simplify codebase

## v0.37 (2025-10-02)
- Remove enum-based procedure phase mapping system (DPLAN-16438)
- Delete InstitutionParticipationPhase, PublicParticipationPhase, and ProcedurePhaseKey enums
- Simplify procedure phase handling by using hardcoded 'configuration' phase for all procedures

## v0.36 (2025-09-30)
- Territory display fix for XML-processed geltungsbereich
- Automatic GIS layer creation from flaechenabgrenzungsUrl in XBeteiligung messages
- Support for MultiPolygon geometries

## v0.35 (2025-09-25)
- fix rabbitMQ message send error for unbound procedures

## v0.34 (2025-09-23)
**Planfeststellung Message Support (DPLAN-16438)**
- Add support for Planfeststellung 0201 message creation in XBeteiligungEventSubscriber
- Enable automatic 201 message generation for new procedures when `feature_procedure_message_pln_create` permission is enabled
- Extend KommunaleProcedureCreater to handle both Kommunal and Planfeststellung message types with union type support
- Add PlanfeststellungInitiieren0201 class integration for K3 system communication

**RabbitMQ Exchange Configuration**
- Refactor exchange configuration from hardcoded parameter to dynamic generation based on project type
- Add getRabbitMqExchange() method for project-specific exchange naming (bau.beteiligung, rog.beteiligung, pfv.beteiligung)
- Remove hardcoded 'bau.beteiligung' exchange in favor of configurable project-based exchanges

**XML Namespace Fixes**
- Fix XML validation failures for Planfeststellung messages by correcting YAML namespace configurations
- Comment out namespace entries for anlage elements to ensure XSD compliance with form="unqualified" specification
- Update README documentation with comprehensive namespace configuration guidance

**Attachment Data Extraction Foundation**
- Add AnlagenExtractor service for extracting attachment metadata from XBeteiligung messages
- Implement AnlageValueObject for structured attachment data representation
- Note: This provides the foundation for attachment handling - actual processing implementation pending

**Test Infrastructure**
- Fix KommunaleProcedureHandlerFactory constructor dependency issues
- Add AnlagenExtractor mock support to test factory
- Resolve PHPUnit test failures with proper dependency injection

- improve rest api documentation

## v0.33.1 (2026-02-05)
- Add X-Addon-XBeteiligung-RoutingKey header for REST API requests

## v0.33 (2025-09-12)
- fix token length check
- improve logging

## v0.32 (2025-09-12)
- fix mysql 5.7 compatibility

## v0.31 (2025-09-12)
- keep php 8.1 compatibility

## v0.30 (2025-09-12)
- technical release

## v0.29 (2025-09-12)
- Enforce minimum auth token length for rest api access
**XBeteiligung Standard Update Version 1.2**
- The 1.2 version seems to be a living standard with ongoing updates.
- Updated XSD files to the latest versions available on ado.

**XSD Validation Fixes**
- Fixed XSD validation failures in XBeteiligung message factory by implementing default fallback codes
- Resolved empty code field issues in StatementMessageFactory mapping functions:
  - `statusDerStellungnahme()`: Default fallback to '1000' (neue Stellungnahme) 
  - `getArtOfStatement()`: Default fallback to '9999' (sonstiges)
  - `getArtOfFeedback()`: Default fallback to '1000' (E-Mail)
  - `getPriority()`: Default fallback to '3' (nicht vergeben)
  - `getAbwaegungVorschlag()`: Default fallback to '5000' (Die Stellungnahme wird zur Kenntnis genommen)
- Fixed Raumordnung procedure phase mapping with fallback to '5000' (Konfiguration betroffene Öffentlichkeit)
- Added comprehensive logging for unknown mapping values with fallback information
- All fallback codes comply with XBeteiligung XSD enumeration requirements

## v0.28 (2025-09-10)
**Routing Key Architecture Implementation**
- Add routing key field to XBeteiligungMessageAudit entity for complete message traceability
- Implement comprehensive routing key parsing and building system with XBeteiligungRoutingKeyParser and XBeteiligungOutgoingRoutingKeyBuilder services
- Replace XML-based AGS extraction with routing key-based customer identification and message routing
- Add complete unit test coverage for routing key services with extensive data providers and validation
- Create IncomingMessageData DTO and RoutingKeyComponents value object for structured routing key handling
- Update message processing architecture to preserve routing keys throughout the entire workflow
- Enhance audit system to store both incoming and outgoing routing keys for complete audit trails

## v0.27 (2025-09-10)
**XBeteiligung Phase Code Updates (DPLAN-16588)**
- Updated participation phase codes: 5300/4300 → 5200/4200
- Renamed phase 'earlyparticipation' to 'renewparticipation' for institution procedures
- Added new 'discussiondate' phase (code 5400/4400) for both participation types

## v0.26 (2025-09-05)
- adjust rabbitmq exchange

## v0.25 (2025-09-05)
**Bug Fixes**
- Fixed division by zero error in WMS URL generation when bounding box has zero width
- Added comprehensive error logging with try-catch-rethrow blocks in event handlers:
  - `newProcedureCreated()`: Logs errors during procedure creation events before rethrowing
  - `onProcedureChanged()`: Logs errors during procedure update/delete events before rethrowing
  - `handleStatementCreatedEvent()`: Logs errors during statement creation events before rethrowing
- Added `WMS_DEFAULT_WIDTH`, `DIMENSION_WIDTH`, and `DIMENSION_HEIGHT` constants to replace magic strings
- Enhanced logging for debugging collapsed/invalid bounding boxes

## v0.24 (2025-09-04)
**Features**
- Added configurable procedure type name support via `addon_xbeteiligung_async_procedure_type_name` parameter

**Bug Fixes**
- Fixed "invalid procedureTypeId value" error by implementing parameter-based procedure type name configuration

## v0.23 (2025-09-03)
**Bug Fixes**
- Fixed uninitialized typed property error in ResponseValue class

## v0.22 (2025-09-03)
**Statement ID Processing Improvements**
- Added `removeStatementIdPrefix()` method to remove `ID_` prefix from statement IDs
- Applied prefix removal to both 0711 (OK) and 0721 (NOK) statement response processing
- Added `STATEMENT_ID_PREFIX` constant to avoid magic strings
- Fixed statement ID length issues for database storage

**Routing Key Processing Improvements**
- Enhanced `XBeteiligungRoutingService::buildOutgoingRoutingKey()` to handle test environment routing keys
- Added special handling for `xyz:0001` AGS codes in test environment 
- Improved routing key format generation for both test and production environments
- Fixed routing key structure to match expected format: `{project}.beteiligung.{agsPart}.{messageType}`

**Kommunale Procedure Update Implementation (DPLAN-15682)**
- Complete error handling in `KommunaleProcedureUpdater`
- Moved `getErrorType()` method to `ProcedureCommonFeatures` base class
- Updated to use `ProcedureServiceInterface::updateProcedureObject()` with
direct EntityManager transactions
- Replaced `determineMessageContextAndDelegateAction()` with streamlined
`processXmlMessage()` method

## v0.21 (2025-08-29)
**RabbitMQ Direct Operations Implementation**

**DirectMessageConsumer & DirectMessagePublisher:**

  - New service implementing direct AMQP queue consumption using `basic_get()`
  to eliminate RPC timeout issues that were causing 30-second AMQPTimeoutException errors.
  - New service for publishing messages directly using `basic_publish()` with persistent
  messaging (delivery_mode: 2) instead of problematic RPC calls.

**Complete RPC Elimination:**

  - Removed timeout-prone RPC request-response pattern from `XBeteiligungMessageTransport`
  and `RabbitMQMessageBroker`.

**Direct XML Processing:**
  - Added `processXmlMessage()` method for handling XML messages without intermediate
  array conversion, returning nullable ResponseValue for acknowledgment-only messages.

**Statement Response Handling:**

  - Implemented proper processing for 711/721 statement acknowledgment messages with audit
  correlation using `findOriginalOutgoing701MessageByStatementId()`.

**Queue Name Mapping:**

  - Added configuration mapping for procedure types to their respective queues
  (bau.beteiligung, pfv.beteiligung, rog.beteiligung).

**Refactor RabbitMQMessageBroker following Symfony best practices (DPLAN-15764)**
  
  **Architecture Improvements:**
  - Extracted XBeteiligungConfiguration for type-safe configuration management
  - Created XBeteiligungRoutingService for routing key logic separation
  - Added XBeteiligungMessageTransport for clean RabbitMQ communication abstraction
  - Implemented XBeteiligungMessageProcessor for centralized message processing
  - Reduced main class complexity from 370 lines to 140 lines (-62%)
  
  **Benefits:**
  - Single Responsibility Principle compliance across all services
  - Enhanced testability with clear service boundaries
  - Type-safe configuration replacing magic string parameters
  - Improved maintainability and reduced coupling
  - Preserved all existing functionality while following Symfony patterns

## v0.20.2 (2025-08-20)
- add logging and add uuid for $requestId

## v0.20.1 (2025-08-20)
- fix (refs DPLAN-15681): Fix XML namespace validation for anlage elements
  - Fixed namespace configuration issue in BeteiligungRaumordnungType that caused `<xbeteiligung:anlage>` elements instead of `<anlage>`
  - Enhanced all XBeteiligung tests to include attachment validation, improving test coverage for namespace issues  
  - Updated README with comprehensive namespace configuration documentation for future standard updates
  - All XBeteiligung service tests now pass XSD validation with proper anlage element structure

## v0.20 (2025-08-05)
- adjust migrations

## v0.19 (2025-08-04)
- Add rabbitmq timeout parameter

## v0.18 (2025-08-04)
- Add comprehensive XBeteiligung message audit infrastructure (DPLAN-16006)
  
  **Core Infrastructure:**
  - New XBeteiligungMessageAudit entity with comprehensive audit tracking
  - XBeteiligungMessageAuditRepository for efficient data access
  - XBeteiligungAuditService providing centralized audit operations
  - Database migration with optimized indexes for high-performance querying
  
  **Complete Message Coverage:**
  - Cockpit (RabbitMQ) incoming messages: procedure creation (401) with planId extraction
  - Cockpit outgoing responses: OK/NOK acknowledgments (411/421) with message linking
  - Statement messages: new statement submissions (701) with statement ID tracking  
  - K3 system messages: procedure lifecycle messages (401/402/409/301/302/309)
  
  **Audit Features:**
  - Status lifecycle tracking: pending → processed/sent/failed
  - Full XML content preservation with metadata (procedure ID, plan ID, statement ID, target system)
  - Message relationship tracking via responseToMessageId for complete audit trails
  - Timestamp tracking (created_at, processed_at, sent_at) for performance analysis
  - Error details capture for failed message processing
  - Configurable via `addon_xbeteiligung_async_enable_audit` parameter (default: true)
  
  **Code Quality Improvements:**
  - Replace magic strings with service constants across codebase
  - Improve method naming clarity (getProcedureMessage → getXmlContent)
  - Remove redundant wrapper methods and unused constructor dependencies
  - Enhanced constant naming consistency
  
  **Documentation & Testing:**
  - Unit test coverage for XBeteiligungAuditService
  - Comprehensive technical documentation with message flow details

- Add dynamic AGS-based routing key system for RabbitMQ communication (DPLAN-15764)
  
  **Dynamic Routing Implementation:**
  - Replace static project prefix routing with dynamic AGS (Amtlicher Gemeindeschlüssel) extraction
  - Outgoing routing: `{project_type}.beteiligung.{sender_organisation}.{sender_ags}.{receiver_organisation}.{receiver_ags}.{message_type}`
  - Incoming routing: `*.cockpit.#` (multi-mandant support)
  - Example: `bau.beteiligung.bdp.020200000099.bap.020100000099.kommunal.initiieren.0411`
  - Project type mapping: Kommunal→bau, Raumordnung→rog, Planfeststellung→pfv
  
  **AGS Data Management:**
  - New XBeteiligungAgsService for dynamic AGS extraction from audit XML
  - Direct AGS extraction from procedure audit messages without database storage
  - Performance-optimized XML parsing with XÖV-compliant AGS code validation
  - Clean separation of concerns between audit storage and AGS extraction
  
  **Multi-tenant Configuration:**
  - Multi-mandant incoming routing with `*.cockpit.#` pattern
  - Remove legacy static routing key parameters
  - Fail-fast error handling with comprehensive logging
  - XÖV-compliant routing key format implementation

## v0.17 (2025-06-30)
- Change xbeteiligung standard from 1.3 to 1.2
- Changed the primary namespace for this addon to XLeitstelle xBeteiligung (xleitstelle.de/xbeteiligung/12)
  as we implement the xBeteiligung standard for public participation workflows.
- Use schema validation within getXmlObject method used in production for test xsds as well.
- Standardize XML namespace handling and improve readability
    - Updated all 28 YAML metadata files (10 input + 18 response messages) to use consistent namespace prefixes
    - Replaced auto-generated namespace prefixes (like `ns-625090a5`) with clean, readable prefixes (`g2g:`, `behoerde:`, `kommunikation:`, `xsi:`)
    - Corrected XML Schema instance namespace prefix from `xs:` to `xsi:` across all response message files
    - Added comprehensive `xml_namespaces` configuration to prevent JMS Serializer from generating random namespace prefixes
    - Removed inconsistent manual namespace handling in favor of unified JMS Serializer approach
    - Updated documentation with proper namespace configuration examples for both input and response messages
- Add PATCH REST endpoint `/addon/xbeteiligung/procedure/update` for XBeteiligung procedure updates
- Refactor and eliminate code duplication between create and update methods in XBeteiligungRestController
- Enhance test coverage with comprehensive PATCH endpoint tests

## v0.10.7 (2025-06-14)

### Fixed
- fix projection definition validation to handle empty projection labels in WMS URL generation

## v0.10.6 (2025-05-16)
- Symfony 6 compatibility
- fix creation of X09 messages
- fix getting map default projection label

## v0.10.5 (2025-05-07)
 - update API responses to include customer information in procedure messages endpoint
 - modify procedure message endpoint to return XML directly with proper Content-Type header

###  v0.16 (2025-06-13)
- XSD Namespace Consistency Fix
  Fixed namespace mismatch between XBeteiligung baukasten and XBau kernmodul XSD files that was preventing successful xsd2php code
  generation.

  Problem: The xbeteiligung-baukasten.xsd file was importing kernmodul with namespace
  http://www.xleitstelle.de/xbau/kernmodul/1/2/1/1, but the kernmodul files were using http://www.xleitstelle.de/xbau/kernmodul/1/2/1.

  Solution: Updated both kernmodul XSD files to use the expected /1/2/1/1 namespace:
- xbau-kernmodul-datentypen.xsd - updated xmlns:xbauk and targetNamespace
- xbau-kernmodul-codes.xsd - updated xmlns:xbauk and targetNamespace

- PHPUnit 11 Compatibility Fix
  Updated test suite to be compatible with PHPUnit 11:
  - Made data provider methods static as required by PHPUnit 11+
  - Refactored MockFactoryTest from extending TestCase to using dependency injection pattern
  - Fixed constructor parameter issues and method visibility
  - Cleaned up unnecessary property declarations in test classes
  - Updated test XML namespace from `xbeteiligung/12` to `xbeteiligung/1/3` and version from 1.1 to 1.3 to match XSD updates

###  v0.15 (2025-05-27)
- fix getting map default projection label
- add procedure origin information to ProcedureMessageController::showNewImportableProcedureMessages api response as
  k3 needs to know if the procedure was created within dplan or if the procedure was originally created within cockpit
- Ensure that config params use `addon_xbeteiligung_async_` prefix

###  v0.14 (2025-05-13)
- Do not send wmsUrl if procedure has no enabled layer.
- Add REST API endpoint `/addon/xbeteiligung/procedure/create` that accepts XML payload directly
- Simplified API accepts raw XML content rather than requiring JSON with messageTypeCode
- The REST API processes messages using the same logic as the RabbitMQ implementation and returns XML responses
- Uses a custom `X-Addon-XBeteiligung-Authorization` header for authentication to avoid interfering with the core application
- Added new parameters for rabbitmq addon_xbeteiligung_async_rabbitMqQueueName,
  addon_xbeteiligung_async_rabbitMqRequestIdGet and addon_xbeteiligung_async_rabbitMqRequestIdSend
- Added creation of 701 messages
- Removed duplicated code
- Enhance logging and error handling
- bug fixing
- Symfony 6 compatibility

## v0.13 (2025-04-08)
- enhance logging
- set the iteration (Durchgangsnummer) by getting it from the procedure
- fix bugs (namespace errors, wrong paths, 409 was not created, $messageClass was missing
  for 401, 402, 409, 301, 302 and 309)

## v0.12 (2025-04-04)
- bumped required demosplan-addon version to v0.51
- fetch orga by 401 included name and set its planners as authorized
- update the standard to 1.3 (new xsd files), mapping of every xsd namespace to
  on php namespace
- generate new schema yml files and php classes from xsd files
- Update the current addon code to be functional with the new 1.3 standard.
- Update XBeteiligungService
- Update ReadMe
- Add handling of public participation procedure phases and institution procedure phases
  for incoming 401 messages
- extract map data from given epsg:4326 territory-polygon and introduce fitting tests.

## v0.11 (2025-02-28)
- add rabbitMQ package
- implement rabbitMQ in services.yml
- adjust AddonMaintenanceEventInterface in eventSubscriber
- create some classes to restructure xbeteiligung-async to can to work on comming stories in future

## v0.10.6 (2025-05-16)
- Symfony 6 compatibility
- fix creation of X09 messages
- fix getting map default projection label

## v0.10.5 (2025-05-07)
 - update API responses to include customer information in procedure messages endpoint
 - modify procedure message endpoint to return XML directly with proper Content-Type header

## v0.10.4 (2025-05-05)
 - swap coords for CRS + special projections instead of SRS
 - return at least the default german basemap

## v0.10.3 (2025-05-02)
- technical release without any changes

## v0.10.2 (2025-05-02)
- provide default boundingbox

## v0.10.1 (2025-04-30)
- generate wms url without relying on basemap as baseLayer.
- include layers within the url.
- set CRS/SRS taking the used wms version into account
- use http query builder to automatically url_encode the Parameters used and for better
  visibility.
- reproject procedureSettingsCoords always stored in EPSG:3857 to the desired projection

## v0.10 (2025-01-13)
- refactor XBeteiligungProcedureChanged Event Listener and PlanningDocumentsLinkCreator
- circumvent removing entities from the unitOfWork computed change set after adding them onFlush

## v0.9 (2024-12-20)
- fix addon version constraint to allow any minor version higher than 0.30

## v0.8 (2024-11-18)
- Log xml messages in default log level info

## v0.7 (2024-11-15)
- add public detail url always to X01 and X02 messages

## v0.6.1 (2024-04-12)
- fix missing documents in 0302 messages

## v0.6 (2024-04-12)
- implement 03xx procedure messages
- introduce new config parameter and new permissions for creation
of different procedure messages (03xx, 04xx)

## v0.5 (2024-02-09)
- use stable addon installer version
- add release script

## v0.4.0 (2023-11-27)
- adjust usages of constants of ElementsInterface.php

## v0.3.1 (2023-11-09)

### Fixed
- BBox might be empty during procedure update or creation

## v0.3.0 (2023-11-09)

### Added
- feature (refs T35051): add files to procedure message
- feature add doctrine EventListener for onFlush event
for detecting procedure changes

### Removed
- feature remove PostProcedureUpdatedEvent for detecting procedure changes

## v0.2.0 (2023-10-11)

### Added
- feature (refs T35088): add missing properties that are relevant for a 402 procedure-update message.

## v0.1.0 (2023-10-11)

Initial release.
