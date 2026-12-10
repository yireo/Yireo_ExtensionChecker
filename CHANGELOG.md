# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.11.1] - 10 December 2026
### Fixed
- Stop scans from aborting with `Connection "default" is not defined` when a scanned file calls `->find('...')` without an installed Magento: a console command list that fails to build is now treated as empty (#71).

## [2.11.0] - 09 December 2026
### Added
- Show the exception trace of a failing scan when running with `-vvv` (#71).

### Fixed
- Stop scans from failing with `Connection "default" is not defined` when no database is configured, by loading the console command list only when needed (#71).

## [2.10.0] - 04 December 2026
### Added
- Report usage of deprecated dependencies, including `@deprecated` parent and imported classes of a module (for instance `Magento\Framework\Registry`).

### Fixed
- Stop reporting a declared `hyva-themes/magento2-theme-module` requirement as both missing and needless when Hyvä is not installed.
- Stop suggesting "Perhaps use ~?" for packages without a known version.
- Report a missing or unparsable `composer.json` once and skip the composer-based scans, instead of aborting the scan or reporting every dependency as missing.
- Collect dependencies of abstract classes, traits and enums, so their requirements are no longer reported as possibly not needed.
- Skip `Test/Eris/` files before autoloading and ignore `giorgiosironi/eris` as a composer requirement.

## [2.9.0] - 02 December 2026
### Added
- Detect Hyvä usage through `hyva.*()` calls, `$viewModels` and `$hyvaCsp` in templates, and `hyva_*` layout handles and filenames. Template and layout patterns are configurable through DI. References to `Hyva\Theme\` classes are detected even when Hyvä is not installed (#31).

### Changed
- Treat Hyvä template references as optional dependencies so modules can ship Hyvä and Luma templates side by side.
- Read each scanned file once for all PHP class detectors instead of rereading it for each detector.

### Fixed
- Stop reporting optional dependencies as missing from `module.xml`.
- Ignore commented-out references in XML, layouts, Knockout templates and PHTML while still scanning Knockout bindings and PHP docblocks (#68).
- Detect dependencies on custom modules outside `vendor/` even when their PHP namespace differs from their registered module name (#44).
- Detect Magento console command references in double quotes and in environments without `app/etc/env.php`; stop treating unrelated calls such as `find('list')` as Symfony command dependencies.

## [2.8.0] - 01 December 2026
### Added
- Detect module dependencies in JavaScript files and KnockoutJS templates: RequireJS module IDs in `define()`, `require()` and templates count as hard requirements, modules in `requirejs-config.js` as soft requirements, and `ui*` aliases map to `Magento_Ui` (#6)

### Changed
- Skip `node_modules` and `bower_components` folders when collecting files, which speeds up scans

### Fixed
- `<remove src="..."/>` instructions in layout XML files no longer count as a module dependency (#34)
- `::class` constants are no longer mistaken for class declarations, and PHP files without a class (like `appserver.php`) are skipped instead of reported as `NoClassNameException`
- File exclusions (`/_files/`, `/Test/Mftf/`, `/Test/Fixture/`) are applied relative to the module folder, so modules located inside a `_files` folder are scanned again
- Integration test classes that can not be autoloaded are reported as debug messages instead of failing the scan
- PHP templates in view folders (like `*.html.php`) are no longer reported as "Class is empty"
- Needless composer and deprecated messages mention the module name
- A `composer.json` without a package name or a license no longer aborts the scan; a missing license is reported instead
- `list-dependencies`, `list-classes` and `create-plantuml-diagram` support `--path`, and `scan` checks all comma-separated paths instead of only the first
- A module detected as soft dependency first and as hard dependency later is treated as hard requirement, and cached components no longer leak between factory instances
- Exceptions are no longer hidden as debug messages in the scan output when not running verbose
- Needless `module.xml` entries listed after a whitelisted module (like `Magento_Store`) are reported again, and ignored entries are no longer reported
- File suffixes are escaped in the file collector pattern

## [2.7.0] - 26 November 2026
### Added
- Suggest Magento core packages instead of their Mage-OS equivalents, and treat `magento/` and `mage-os/` dependencies as equal when scanning
- Document security considerations in README and SECURITY (module and `var/` folders must not be writable by less-trusted users)

### Changed
- Fetch a pinned SPDX license list (v3.29.0) with timeouts, cache it in `var/yireo_extensionchecker/` and load it only once per scan; when it can not be fetched, warn and skip the license check instead of aborting the scan

### Fixed
- Security: prevent shell injection through the `--magento-version` option of `check-magento-version`, which now only accepts `2.x.y` and `2.x.y-pN`
- Security: `diff:*` and `autofix:*` commands refuse to read or write a symlinked `composer.json` or `etc/module.xml`, or a file outside of the module folder
- Security: cache files (SPDX license list, composer data) are no longer read or written through symbolic links anywhere below `var/`
- Security: harden the `module.xml` suggestion: escape module names, drop any DOCTYPE with entity declarations from the copied header, always declare UTF-8 and parse `module.xml` files without network access
- Security: escape module-controlled strings (exception messages, table cells, file paths, debug messages) in console output, so they can not inject style tags or terminal escape sequences
- Non-string entries in the `ignore` list of `.yireo-extension-checker.json` no longer match every component, and non-string composer licenses are reported as issues instead of passing silently
- The checker configuration is loaded per module, so the ignore list of the first module is no longer applied to every module in the same scan (#69), and a malformed `.yireo-extension-checker.json` is ignored
- Valueless `--skip-license-check`, `--hide-deprecated` and `--hide-needless` flags are treated as enabled (#64)
- `scan --format=json` always outputs parseable JSON: errors and debug messages go to stderr, and debug messages no longer count as findings or make a clean scan exit with 1
- `check-magento-version` compares exact patched versions (like `104.0.7-p3`), reports invalid module constraints instead of failing and flags unsatisfied requirements as warnings
- Restore the working directory after running composer commands, and keep the existing `php` requirement and skip `require-dev` dependencies already in `require` in the suggested `composer.json`

## [2.6.1] - 19 October 2026
### Added
- Add `diff:module-xml` and `diff:composer-json` commands to show differences between the current and suggested files
- Add `autofix:module-xml` and `autofix:composer-json` commands to replace the current files with the suggested ones
- Require `sebastian/diff` for generating unified diffs
- Suggest `^5.0 | ^6.0 | ^7.0` as version constraint for `symfony/console` in `suggest:composer-json` command

### Fixed
- Require guzzlehttp/guzzle ^7.15.2 to exclude vulnerable versions
- `suggest:module-xml` keeps the header (XML declaration, comments) and additional `<module>` attributes of the current `module.xml`
- `suggest:module-xml` no longer adds an empty line before `</sequence>` and skips `<sequence>` when there are no dependencies
- Move suggestion logic from commands into `ModuleXmlSuggestion` and `ComposerJsonSuggestion` classes
- `suggest:composer-json` outputs an empty `require` section as `{}` instead of `[]`
- `suggest:composer-json` throws a clear error when `composer.json` is missing or invalid

## [2.6.0] - 16 October 2026
### Added
- Add `--with-php` flag to `suggest:composer-json` command
- Suggest test-only dependencies for require-dev
- Flag components only used within Test/ as dev requirement
- Suggest `^1.0 || ^2.0 || ^3.0` as version constraint for `psr/log` in `suggest:composer-json` command

### Fixed
- Detect packages of abstract classes (like `phpunit/phpunit` via `PHPUnit\Framework\TestCase`)
- Skip any dependency with the word `functional-tests`
- Allow ignores of non-existent module.xml entries

## [2.5.13] - 19 May 2026
### Fixed
- When suggesting composer.json, do not override original semver

## [2.5.12] - 20 October 2025
### Fixed
- Normalize class names in getComponentByClass method, fixes #66

## [2.5.11] - 16 October 2025
### Fixed
- Additional debugging with -vvv
- Remember components already created

## [2.5.10] - 09 October 2025
### Fixed
- Copy generic CI/CD files
- Make sure ignore list is only loaded once
- Implement ignore-list in missing dependencies
- Upgrade actions/checkout@v4
- Upgrade GitHub Action to PHP 8.3 and Magento 2.4.7
- Add exception if (dependent) module really can't be found
- Steps to depend less on module to be enabled

## [2.5.9] - 05 June 2025
### Fixed
- Add option to skip license validation in composer.json #62 @iranimij
- Remove `Composer\Console\Input\InputArgument` #61 @frqnck
- Add $moduleName to output messages where not currently implemented #60 @gwharton

## [2.5.8] - 02 June 2025
### Fixed
- Suggest composer output CLI based on current composer.json

## [2.5.7] - 28 May 2025
### Fixed
- Fix wildcard output for `ext-` in new CLI

## [2.5.6] - 28 May 2025
### Fixed
- New CLI for suggesting composer.json and module.xml

## [2.5.5] - 22 May 2025
### Fixed
- Add `.yireo-extension-checker.json` file

## [2.5.4] - 22 May 2025
### Fixed
- Search PHTML templates for classes

## [2.5.3] - 17 May 2025
### Fixed
- Add composer/composer to deps because of usage Composer API
- Properly find classes behind factory classes
- Update MODULE.json
- Detect PHP classes in etc/ XML files
- Remove default param
- Do not skip abstract classes and interfaces when finding deps
- Do not skip test classes
- Add PHP 8.4
- Detect invalid composer license
- If no composer name, show module name

## [2.5.2] - 27 April 2025
### Fixed
- Prevent error if not semver version
- Fix PHP 8.4 deprecations
- Drop PHP 7.4
- Allow for whitelisting specific modules like `Magento_Store`

# [2.5.1] = 21 January 2025
### Fixed
- Not every occurance of find() is a CLI command (#58 @gwharton)

# [2.5.0] = 6 January 2025
### Fixed
- Prevent deps from deps to be reported #26

### Added
- New command `inspect-class`

# [2.4.4] = 29 August 2024
### Fixed
- Prevent exception when require and/or require-dev is empty

# [2.4.3] = 23 August 2024
### Fixed
- Fixes for dev requirements

# [2.4.2] = 12 August 2024
### Fixed
- Changed call in Nikic parser


# [2.4.1] = 24 June 2024
### Fixed
- Added JSON format to module list output

# [2.4.0] = 21 June 2024
### Added
- New CLI `yireo_extensionchecker:list:modules` (module name, enabled/disabled, composer version)

# [2.3.4] = 8 May 2024
### Fixed
- Do not pick up on nodes that are functions #54 @sprankhub

# [2.3.3] = 10 April 2024
### Fixed
- Remove exception for module with no sequence #52 @iranimij

# [2.3.2] = 26 March 2024
### Fixed
- Fix name issues #50 @iranimij

# [2.3.1] = 3 February 2024
### Fixed
- Additional fixes in performance

# [2.3.0] = 12 December 2023
### Added
- Check multiple modules at once by passing comma-seperated module-names to scan command #46 @iranimij


# [2.2.10] = 3 November 2023
### Fixed
- Detect more dependencies

# [2.2.9] = 15 October 2023
### Fixed
- Cleanup old code with dynamic properties

# [2.2.8] = 28 February 2023
### Fixed
- Add compatibility with older `composer` commands that lack `no-scripts` flag

# [2.2.7] = 21 February 2023
### Fixed
- Argument type compilation error

# [2.2.6] = 27 December 2022
### Added
- Add difference between hard and soft dependencies
- Add XML-file collector for `etc/` folder

### Fixed
- Make sure no table is outputted when messages count 0

# [2.2.5] = 5 December 2022
### Added
- New CLI `yireo_extensionchecker:list-classes`
- New CLI `yireo_extensionchecker:create-plantuml-diagram`

# [2.2.4] = 17 November 2022
### Fixed
- Fix path in DI proxy

# [2.2.3] = 17 November 2022
### Fixed
- Issue with missing DI proxy during M2 installation (also with Integration Tests) #38

# [2.2.2] = 15 November 2022
### Fixed
- Fix PHP 7.4 issues

# [2.2.1] = 15 November 2022
### Added
- Detect classnames referred to via Magento CLI `find('console:command')` 

# [2.2.0] = 11 October 2022
### Added
- New template parsing
- Simple detection of `Hyva_Theme` deps

# [2.1.4] = 11 October 2022
### Fixed 
- Typo prevents missing module.xml deps to be reported
- Implement verbose flag with some debugging
- Set default values for RuntimeConfig

# [2.1.3] = 8 October 2022
### Added
- First draft of CLI to check module compat with certain Magento version

### Fixed 
- Make sure that non-namespaced classes are picked up as well (#30)
- Reimplement flag "hide-needless" again

# [2.1.2] = 7 October 2022
### Fixed
- Remove exception when zero PHP files are found (#28)
- Don't suggest version for PHP dep and ext- deps (#27)

# [2.1.1] = 5 October 2022
### Fixed
- PHP comma not working in PHP 7.4 (#25 @sprankhub)

# [2.1.0] = 4 October 2022
### Added
- Add XML Layout detector to find component dependencies
- Added GitHub Actions for integration tests
- Use `nikic/php-parser` to better detect used FQCN

# [2.0.4] = 29 September 2022
### Fixed
- Only show exception messages in output with verbosity set
- Additional tests and fixes

# [2.0.3] = 29 September 2022
### Fixed
- Skip various needless errors
- Support for imported namespaces separated by comma
- Prevent incorrect imported namespaces from causing issues

# [2.0.2] = 29 September 2022
### Fixed
- Detect imported classes in a filename manually using a simple regex
- Swap return codes in CLI commands because 0 means ok 

# [2.0.1] = 28 September 2022
### Fixed
- Fixed PHP 7.4 compat issue in Message/Message.php

# [2.0.0] = 28 September 2022
### Removed
- Huge rewrite of entire logic

### Added
- JSON format to CLI output
- Suggest version number if set to wildcard

### Fixed
- Make sure invalid FQDN doesn't throw PHP Fatal Error

# [1.2.17] = 21 September 2022
### Fixed
- Find composer packages where registration.php is not in root #22

# [1.2.16] = 19 September 2022
### Fixed
- Fix wrong CLI command name

# [1.2.15] = 20 August 2022
### Fixed
- Correctly report source of deprecated class #21

# [1.2.14] = 8 August 2022
### Fixed
- Properly pick up on injected interfaces too
- Support multiple namespace tokens
- Fix token warning on PHP 7.4

# [1.2.13] = 8 August 2022
### Removed
- Moved CLI to https://github.com/yireo/Yireo_ExtensionCheckerCli

# [1.2.12] = 1 August 2022
### Fixed
- Remove non-JSON lines from composer output

# [1.2.11] = 30 July 2022
### Added
- Allow Command to be run without installing Magento #19 (@lbajsarowicz)

### Fixed
- Typo in class inspector line 122 (issue 20)

# [1.2.10] = 10 July 2022
### Removed
- Moved all non-scan related CLI to Yireo_ExtensionValidationTools
- Removed dep with Magento_Store
- Removed `setup_version`
- Dropped support for PHP version 7.3 or lower

# [1.2.9] = 7 July 2022
### Added
- Integration tests
- Added new messages system for feedback from scan back to console
- Added `Component` class for modules, libraries and other package types

### Fixed
- Non-existing module for known module will now throw an error
- Report composer missing for any component missing #16

### Removed
- Moved `Scan/Module` to `Util/ModuleInfo`
- Removed output and input from main class, replaced with messages

# [1.2.8] = 2 June 2022
### Added
- Additional exceptions and debug statements for analysing errors
- Hide warning about missing constants with different PHP versions

# [1.2.7] = 28 May 2022
### Fixed
- Bump version

# [1.2.6] = 25 April 2022
### Fixed
- Make sure packages are properly detected from class names

# [1.2.5] = 25 April 2022
### Fixed 
- Fix bug with namespace (check T_NAME_QUALIFIED)

# [1.2.4] = 25 April 2022
### Added
- Scan for used interfaces too
- Make sure to import FQDN to avoid bugs
- Add GraphQL detection
- Add simple unit tests to safeguard refactoring
- Verbose flag (`-v`) for better debugging

# [1.2.3] = 16 April 2022
### Added
- New command for generate PHPUnit unit tests
- Upgraded deps to allow for PHP 8 compat

# [1.2.2] = 30 November 2020
### Fixed
- Do not disallow wildcard for PHP extensions

# [1.2.1] - 20 November 2020
### Fixed
- Fix class name detection
- Scan for deps with version set to wildcard


# [1.2.0] - 29 July 2020
### Added
- New CLI to check versioning of composer.json file

## [1.1.3] - 2020-07-29
### Added
- Magento 2.4 compat

## [1.1.2] - 2020-02-29
### Added
- PHPCS compliance

## [1.1.1] - 2019-07-11
### Added
- Add an exit code 1 if warnings are found

## [1.1.0] - 2019-06-28
### Added
- This CHANGELOG
- Better checks to see if class is instantiable
- Use preferences to translate interfaces into classes
