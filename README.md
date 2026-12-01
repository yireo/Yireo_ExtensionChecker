# Yireo ExtensionChecker

<!-- badges.specs.start -->
<div class="github-specs-badges">

![Magento version](https://img.shields.io/badge/Magento-2.4.6%20%7C%202.4.9-orange)
![PHP version](https://img.shields.io/badge/PHP-8.2%E2%80%938.5-777BB4)
![License](https://img.shields.io/badge/License-OSL--3.0-blue)
![Latest Version](https://img.shields.io/packagist/v/yireo/magento2-extensionchecker)

</div>
<!-- badges.specs.end -->

This extension validates the code of other extensions and is complementary to static code analysis tools like PHPCS.

## Example usage

    bin/magento yireo_extensionchecker:scan --module Yireo_ExampleAdminhtml

Running this command might give the following output:

    Dependency "Magento_Backend" not found module.xml
    Dependency "Magento_Ui" not found module.xml
    Dependency "magento/module-backend" not found composer.json. Current version is 101.0.2
    Dependency "magento/module-ui" not found composer.json. Current version is 101.1.2
    Dependency "psr/log" not found composer.json. Current version is 1.1.0

The output gives a hint to what to add to `composer.json`. For instance, a composer requirement `magento/module-ui` should be added and this could have a version constraint `^101.1` to match semantic versioning. Theoretically, this could also be `^101.0` or even `^100.0|^101.0`, but for this, deep-code analysis (by you) would be needed.

Note that you can also pass multiple modules to the `--module` flag by separating them with a comma:
```bash
bin/magento yireo_extensionchecker:scan --module Yireo_Example1,Yireo_Example2,Yireo_Example3
```

Listing dependencies (as in: dependencies detected by this ExtensionChecker) could be done with the following command: 
```bash
bin/magento yireo_extensionchecker:list-dependencies --module Yireo_Example
bin/magento yireo_extensionchecker:list-dependencies --module Yireo_Example --format=json | jq
```


## Installation
Install the module as a composer requirement for developer environments:

    composer require --dev yireo/magento2-extensionchecker
    bin/magento module:enable Yireo_ExtensionChecker
    
Note that if you want to scan a module, this module also needs to be enabled. Personally, we use this extension in our CI/CD chain, to make sure zero issues are reported at all times.

## Deprecated dependencies
Class dependencies (injected via the constructor) are inspected to see if they are deprecated, for the used Magento version. You can skip this behaviour by adding a flag `--hide-deprecated` to the command:

    bin/magento yireo_extensionchecker:scan --module Yireo_Example --hide-deprecated=1

## Undeclared dependencies
Class dependencies (injected via the constructor) are traced back to their corresponding module (or the framework or something else), which should be reflected upon in the `composer.json` file and the `module.xml` file. Of each composer dependencies, the current version is also reported.

Soft requirements (like modules only referred to in layout XML, `requirejs-config.js` or Hyvä templates) are not reported as missing in `composer.json` or `module.xml`, because these are only used if the targeted module is present. If a soft requirement is listed in `module.xml` anyway, it is not reported as needless either.

Also, by tokenizing the PHP source, it is detected whether the `composer.json` file should reflect a specific PHP extension (for example, `ext-json`) when an extension-specific PHP function is used (for example, `json_encode`).

## JavaScript and KnockoutJS templates
JavaScript files under `view/` and KnockoutJS templates under `view/*/web/template/` are scanned for RequireJS module IDs (like `'Magento_Checkout/js/model/quote'`) and for the aliases `uiComponent`, `uiRegistry`, `uiElement`, `uiLayout` and `uiCollection` (which point to `Magento_Ui`):

- Modules used in `define()`, `require()` or KnockoutJS templates count as hard requirements, which need to be added to `composer.json` and `module.xml`.
- Modules mentioned in `requirejs-config.js` (mixins, `map`, `shim`, `paths`) count as soft requirements only, because these are only used if the targeted module is present.
- Library IDs without a module prefix (like `jquery` or `mage/url`) are ignored, as are comments, `*.min.js` files, files larger than 1 MB, the folders `node_modules` and `bower_components` and files symlinked from outside of the module.

If a JavaScript dependency is reported that you consider optional, add it to the `ignore` list of the `.yireo-extension-checker.json` file (see below).

## Hyvä Themes
Usage of the Hyvä Themes module `Hyva_Theme` is detected as well:

- PHTML templates that call the `hyva` JavaScript API (like `hyva.modal()` or `hyva.formValidation()`) or that use `$viewModels->require` or `$hyvaCsp` count as soft requirements, because Hyvä templates are often shipped next to Luma templates.
- Layout XML files that refer to a `hyva_*` layout handle (like `<update handle="hyva_modal"/>`) or that are named `hyva_*.xml` count as soft requirements.
- PHP classes in the `Hyva\Theme\` namespace count as hard requirements, even when Hyvä is not installed in the environment running the checker.

The template and layout patterns can be changed through the `patterns` (and `fileNamePatterns`) constructor arguments of the classes `Yireo\ExtensionChecker\ComponentCollector\TemplateComponentCollector` and `Yireo\ExtensionChecker\ComponentCollector\LayoutComponentCollector` in a `di.xml` file. The namespace mapping is available through the argument `namespaceModules` of `Yireo\ExtensionChecker\PhpClass\ComponentCollector`.

## @todo: Hard-coded Proxies
A Proxy is a DI trick which should be configured in the `di.xml` file of a module and not be hard-coded in PHP. The extension could report this.

## @todo: Check other methods for signature
If another method than the constructor contains type hints for imported namespaces, those namespaces lead to further dependencies with the module. For example, if a specific method returns an object of type `Magento/ModuleX/SomeInterface` then `Magento_ModuleX` would need to be reported as a dependency.

## @todo: Scan for `@since`
Scan class dependencies for `@since` and double-check if this minimum version matches with the composer requirements.

## File `.yireo-extension-checker.json`
Sometimes a scan shows that dependencies are not needed, even though you disagree. To override this, you can add a file
`.yireo-extension-checker.json` to your module folder with a content like the following:

```json
{
  "ignore": [
    "Yireo_Example",
    "yireo/magento2-example"
  ]
}
```


## Tip: Check multiple modules 
You can quickly check upon multiple modules with a command like this:

```bash
bin/magento yireo_extensionchecker:scan --module $(bin/magento module:status --enabled | grep -e Yireo_ | awk '{printf "%s%s",sep,$0; sep=","} END{print""}') --hide-needless 1 --hide-deprecated 1
```

## Generate module.xml
Based on the found dependencies, a sample `module.xml` output can be generated. Note that you will need to copy and paste the output yourself:

```bash
bin/magento yireo_extensionchecker:suggest:module-xml Yireo_Example
```

Likewise, the `require` section of the `composer.json` file can be generated too:

```bash
bin/magento yireo_extensionchecker:suggest:composer-json Yireo_Example
```

Dependencies that are only used by PHP classes within the module its `Test/` folder (like `phpunit/phpunit` or `yireo/magento2-integration-test-helper`) are suggested within the `require-dev` section instead. Existing `require-dev` entries are kept.

To also add a PHP requirement (`>=8.2 <8.6`, unless a `php` requirement already exists), add the `--with-php` flag:

```bash
bin/magento yireo_extensionchecker:suggest:composer-json Yireo_Example --with-php
```

The suggested `module.xml` keeps everything before the `<config>` element of the current file (like the XML declaration and a license comment), as well as additional attributes of the `<module>` element (like `setup_version`).

## Show differences with the current files
To compare the current `etc/module.xml` or `composer.json` file with the suggested version, use the `diff` commands. These output a unified diff and, just like the `diff` tool, exit with `0` when there are no differences and with `1` when there are:

```bash
bin/magento yireo_extensionchecker:diff:module-xml Yireo_Example
bin/magento yireo_extensionchecker:diff:composer-json Yireo_Example
bin/magento yireo_extensionchecker:diff:composer-json Yireo_Example --with-php
```

## Automatically fix the current files
To replace the current `etc/module.xml` or `composer.json` file with the suggested version, use the `autofix` commands. The applied changes are shown as a diff:

```bash
bin/magento yireo_extensionchecker:autofix:module-xml Yireo_Example
bin/magento yireo_extensionchecker:autofix:composer-json Yireo_Example
bin/magento yireo_extensionchecker:autofix:composer-json Yireo_Example --with-php
```

Make sure to review the changes (for instance with `git diff`) before committing them.

## Security considerations
- Scanning a module loads and executes its PHP code: classes are autoloaded and inspected with Reflection (`PhpClass/ClassInspector.php`, `PhpClass/ComponentCollector.php`), and `PhpClass/ClassInspector/CommandClassDetector.php` builds the Magento CLI application, which instantiates all console commands. Only scan untrusted code in a disposable environment (like a container or CI job).
- Install this extension as a development dependency only: `composer require --dev yireo/magento2-extensionchecker`.
- The `autofix` commands write `etc/module.xml` and `composer.json` of the given module. Symbolic links and paths outside of the module folder are refused.
- The symbolic link check of the `autofix` commands (and of the caches in `var/`) is done right before writing, but does not protect against concurrent changes. Make sure that the module folder and the Magento `var/` folder are not writable by less-trusted users.
- The `check-magento-version` command runs `composer show magento/product-community-edition <version>` (with `--no-plugins --no-scripts`) and only accepts versions like `2.4.7` or `2.4.7-p3`.
- The license check of the `scan` command fetches a pinned version of the SPDX license list from GitHub over the network and caches it in `var/yireo_extensionchecker/`. Skip it with `--skip-license-check`.

## Current status

<!-- badges.test.start -->
<div class="github-pipeline-badges">

![Static Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_ExtensionChecker/static-tests.yml?label=static-tests)
![Unit Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_ExtensionChecker/unit-tests.yml?label=unit-tests)
![Integration Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_ExtensionChecker/integration-tests.yml?label=integration-tests)
![Playwright](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_ExtensionChecker/playwright.yml?label=playwright)
![DI Compilation](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_ExtensionChecker/compile.yml?label=compile)

</div>
<!-- badges.test.end -->
