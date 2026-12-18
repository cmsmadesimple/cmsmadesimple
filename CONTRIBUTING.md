# Contributing to CMS Made Simple

Thank you for your interest in contributing to CMS Made Simple (CMSMS 🤯)!  
We welcome contributions from the community to help make our content management system even better.
This page describes how to maintain a copy of CMSMS for development purposes.  
>This is the way ...
## Code of Conduct

By participating in the CMSMS community, you agree to abide by our [Code of Conduct](CODE_OF_CONDUCT.md). 


## The repository
This our official repository : [https://github.com/cmsmadesimple/cmsmadesimple](https://github.com/cmsmadesimple/cmsmadesimple)  
As of the reading of this document, the latest version is ![latest](https://badgen.net/github/release/cmsmadesimple/cmsmadesimple)


## Forking the repository
Use Github to fork the repository, as per [this guide](https://docs.github.com/en/get-started/quickstart/fork-a-repo).  
Forking core does not fork its modules. For module work, fork the [affected module](#where-to-submit-a-bug-report-or-feature-request) separately.

## Development Setup

Clone your fork into a new directory. Replace `YOUR-USERNAME` with your GitHub username.

```sh
git clone --recurse-submodules git@github.com:YOUR-USERNAME/cmsmadesimple.git
cd cmsmadesimple
git remote add upstream https://github.com/cmsmadesimple/cmsmadesimple.git
```

For a local development site, use a separate installation and database. Copy its [config.php](#setup-configphp) into the checkout, adjust any paths and point the local web server at the checkout. Keep credentials and site data out of Git.

Core pins each module to a specific commit. [`.gitmodules`](.gitmodules) lists the paths and repository URLs. If you cloned without submodules, or after you pull core changes or switch branches, save your module work and run the following from the core root.

```sh
git submodule update --init --recursive
git submodule status --recursive
```

See [Getting the core modules](README.md#getting-the-core-modules) for help interpreting the output. For changes inside a module, follow [Contributing to a core module](#contributing-to-a-core-module).

## Where to submit a bug report or feature request

For a core module, open the **bug report (BR)** or **feature request (FR)** in that module's GitHub Issues tracker. Search for an existing issue before opening a new one. Submit the related pull request to the same module repository.

| Module | Issue tracker |
| --- | --- |
| AdminSearch | [module-admin-search](https://github.com/cmsmadesimple/module-admin-search/issues) |
| CMSContentManager | [module-cms-content-manager](https://github.com/cmsmadesimple/module-cms-content-manager/issues) |
| CMSMailer | [module-cms-mailer](https://github.com/cmsmadesimple/module-cms-mailer/issues) |
| CmsJobManager | [module-cms-job-manager](https://github.com/cmsmadesimple/module-cms-job-manager/issues) |
| DesignManager | [module-design-manager](https://github.com/cmsmadesimple/module-design-manager/issues) |
| FileManager | [module-file-manager](https://github.com/cmsmadesimple/module-file-manager/issues) |
| FilePicker | [module-file-picker](https://github.com/cmsmadesimple/module-file-picker/issues) |
| MicroTiny | [module-micro-tiny](https://github.com/cmsmadesimple/module-micro-tiny/issues) |
| ModuleManager | [module-module-manager](https://github.com/cmsmadesimple/module-module-manager/issues) |
| Navigator | [module-navigator](https://github.com/cmsmadesimple/module-navigator/issues) |
| News | [module-news](https://github.com/cmsmadesimple/module-news/issues) |
| Search | [module-search](https://github.com/cmsmadesimple/module-search/issues) |
| TwoFactor | [module-two-factor](https://github.com/cmsmadesimple/module-two-factor/issues) |
| UserGuide | [module-user-guide](https://github.com/cmsmadesimple/module-user-guide/issues) |

Use the core project's [bug tracker](https://dev.cmsmadesimple.org/bug/list/6) or [feature tracker](https://dev.cmsmadesimple.org/feature_request/list/6) only for changes to CMSMS itself. If a change spans core and a module, link the two issues. Report security issues privately to the core team.

## Reporting Bugs

Check the [forum](https://forum.cmsmadesimple.org) for related discussions and try to reproduce the bug on the latest stable release.

When submitting a bug report, please include:
- Your CMSMS version
- PHP version and server environment details
- MySQL/MariaDB version
- A clear description of the steps to reproduce
- Any relevant error messages or logs
- Any modifications or custom modules installed

Name the fix branch after the issue number, for example `BR-45678` for issue #45678.

## Suggesting Enhancements

Open a feature request in the appropriate tracker above. Include the following details.

- A clear use case for the enhancement
- How it benefits CMSMS users
- Any potential impacts on existing functionality
- Consideration for backward compatibility

Use the issue number for the branch name, for example `FR-12345` for issue #12345.

## Pull Requests

### Module changes

Only members of [Dev Team](https://github.com/orgs/cmsmadesimple/teams/dev-team) may push directly to a module's `main` branch. Everyone else must fork the module repository and submit a pull request against its `main` branch. Reference the module issue in the pull request. See [Contributing to a core module](#contributing-to-a-core-module) for a worked example using News.

### Core changes

For a change to CMSMS itself, create a branch in your core checkout. Substitute the appropriate BR or FR branch name.

```sh
git fetch upstream
git switch -c FR-12345 upstream/master
git submodule update --init --recursive
```

After committing your core changes, review the diff and push your branch to your fork. Replace `FR-12345` with your branch name.

```sh
git fetch upstream
git diff --submodule=log upstream/master...HEAD
git push -u origin FR-12345
```

Open a [pull request from your fork](https://docs.github.com/en/pull-requests/collaborating-with-pull-requests/proposing-changes-to-your-work-with-pull-requests/creating-a-pull-request-from-a-fork) targeting `cmsmadesimple/cmsmadesimple:master`. Check that the diff includes only the module updates you intended.

### Pull Request Guidelines

- Follow the CMSMS coding standards
- Maintain PHP 7.4+ compatibility
- Ensure backward compatibility when possible
- Add PHPUnit tests for new features
- Update the relevant documentation
- Keep security in mind - CMSMS is used in production environments

## Style Guidelines

### Code Formatting

- Follow reasonable coding standards
- Use meaningful variable and function names
- Comment complex logic
- Use consistent indentation (4 spaces)
- Follow CMSMS naming conventions for modules and classes

### PHP Standards

- Write PHP 7.4+ compatible code
- Use type hints where appropriate
- Follow SOLID principles
- Use prepared statements for all database queries
- Properly escape output using appropriate methods

### Commit Messages

Format:
```
[Component] Brief description

Detailed explanation if needed
Reference to Feature Request FR-# or Bug Report BR-#
```

Example:
```
[AdminUI] Add responsive tables to content list
- FR-12345
- Implement responsive table layout
- Add mobile-friendly sorting
- Update documentation
```

## Documentation

- Update the [Documentation](https://docs.cmsmadesimple.org) when adding features
- Add PHPDoc blocks to new classes and methods
- Include code examples for API changes
- Update the changelog

## Module Development

### Contributing to a core module

Each core module has its own Git history. Fork the module repository listed in [`.gitmodules`](.gitmodules). For example, fork [module-news](https://github.com/cmsmadesimple/module-news) to work on `modules/News`.

A submodule checkout usually starts at a detached HEAD. Create a branch before editing. Run these commands from the core root, adding the `fork` remote only once.

```sh
git -C modules/News remote add fork git@github.com:YOUR-USERNAME/module-news.git
git -C modules/News fetch origin
git -C modules/News switch -c BR-45678 origin/main
```

Test the change in your local CMSMS site. Commit inside the module and push the branch to your module fork.

```sh
git -C modules/News add -p
git -C modules/News commit -m "[News] Fix article display for BR-45678"
git -C modules/News push -u fork BR-45678
```

Open a pull request against `cmsmadesimple/module-news:main`. Core will show the module as modified while you test a different revision. Keep that change out of unrelated core commits. Leave the shared URL in `.gitmodules` unchanged.

### Checking and testing module updates

After pulling core changes, use [Development Setup](#development-setup) to check out the revisions core pins. To test newer module commits, including unreleased changes, run the following from the core root.

Check all initialized modules for incoming commits without changing their working files. Each module with updates appears above its commit list.

```sh
git submodule foreach --quiet '
  git fetch --quiet origin main || exit 1
  if ! git merge-base --is-ancestor origin/main HEAD; then
    echo "$sm_path"
    git log --oneline HEAD..origin/main
  fi
'
```

Save any local work first. On an integration checkout where each module is on a clean `main` branch with no local commits, update all modules and review the changes.

```sh
git submodule update --remote --merge
git status
git diff --submodule=log
```

`--remote` follows each module's configured remote branch (by default the remote's HEAD). `--merge` keeps the current branch checked out. It can merge upstream changes into a feature branch or create a local merge commit if histories diverge. It does not switch a detached checkout to `main`.

To test only News, use `git submodule update --remote --merge modules/News` instead. For a detached integration checkout, use `git submodule update --remote` to check out upstream revisions directly.

Test the site before recording any updates. These commands leave the core references uncommitted. Stage only the modules you intend to update, as described below.

### Updating the module revision in core

After the module change merges, use the commit available in the official module repository. A squash merge can produce a different commit from the one on your branch.

On a core branch, replace `MERGED_COMMIT` with the full merged commit ID. Run these commands from the core root with your module work saved.

```sh
git -C modules/News fetch origin
git -C modules/News switch --detach MERGED_COMMIT
git add modules/News
git diff --cached --submodule=log
```

Test the pinned revision with core, commit the updated reference and open a separate core pull request linking the module pull request. Other contributors must be able to fetch the pinned commit from the official repository.

### Module guidelines

When developing modules:
- Use the [god sent Tutorial](https://docs.cmsmadesimple.org/uploads/Module_Writing_Tutorial.pdf) if starting from scratch
- Follow the CMSMS module API
- Use standard module interfaces where appropriate
- Include language files for internationalization
- Provide clear documentation
- Include upgrade scripts if needed

## Testing

- Write PHPUnit tests for new features
- Test across supported PHP versions
- Test with different database types (MySQL, MariaDB)
- Verify admin and frontend functionality
- Test with different themes and templates

## Security

- Follow secure coding practices
- Use CMSMS's built-in security features
- Properly sanitize all input
- Use parameterized queries
- Implement proper permission checks
- Report security issues privately to the core team

## Getting Help

- Visit the [CMSMS Forum](https://forum.cmsmadesimple.org)
- Join the [CMSMS Slack](https://www.cmsmadesimple.org/support/documentation/chat)
- Check the [Official Documentation](https://docs.cmsmadesimple.org)
- Contact the core development team on the forum

## License

CMS Made Simple is released under [the GNU General Public License v3](LICENSE) or later. By contributing, you agree that your contributions will be licensed under the same terms.

Thank you for contributing to CMS Made Simple!





## Setup config.php
The config.php file is a crucial part of any CMSMS installation. It is where you can define various settings and options that will be used throughout your site. Copy the provided bak.config.php and rename it config.php. You will find more information about the available parameters in the config.php [Reference here](https://docs.cmsmadesimple.org/configuration/config-file/config-reference)

```php
<?php
# CMS Made Simple Configuration File
# Documentation: /doc/CMSMS_config_reference.pdf
#
$config['dbms'] = 'mysqli';
$config['db_hostname'] = 'localhost';
$config['db_username'] = 'your_database_username';
$config['db_password'] = 'your_database_password';
$config['db_name'] = 'your_database_name';
$config['db_prefix'] = 'cms_';

// Timezone setting
$config['timezone'] = 'UTC';

// Site settings
#$config['root_url'] = 'http://yourwebsite.com/';
#$config['upload_url'] = 'http://yourwebsite.com/uploads/';
#$config['uploads_path'] = '/path/to/your/cms/uploads/';

// Other settings...
#$config['url_rewriting'] = 'mod_rewrite';
#$config['page_extension'] = '/';
#$config['permissive_smarty'] = true;
// ...

// Error reporting
#$config['debug'] = false; // Set to true for debugging purposes
?>
```
