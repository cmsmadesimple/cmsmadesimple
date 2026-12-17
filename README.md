# CmsMadeSimple
CMS Made Simple is an Open Source Content Management System.
It's built using PHP and the Smarty Engine, which keeps content, functionality, and templates separated.
More [on our website](https://www.cmsmadesimple.org/about/cms-made-simple)

## We are on GITHUB 🎇
Finally, CMS Made Simple made it on Github.
As of the reading 🤞 of this document, the latest version is ![latest](https://badgen.net/github/release/cmsmadesimple/cmsmadesimple)

Please be patient with us as we are still learning how to use Github. To that regard, we welcome any suggestions through our [Slack Channel](https://www.cmsmadesimple.org/support/documentation/chat) mainly, as we are not yet opening issues on Github  
We thank you for your patience and understanding 😇.

## But we are still on our favorite forums and Slack Channel

While our presence on Github will move some of the discussions here, the [Forums](https://forum.cmsmadesimple.org/) and Slack are not going anywhere and will continue to serve their purpose 🫡.  
Over time, this will be further clarified and implemented, but the main idea is :

- Github for code (and soon related discussions and issues)
- Forums for discussions (as ever, that is our users' home 🏠)
- Slack for support (as a quick or not 🤦‍♂️ chat)
  
Don't forget our **forums provide help in multiple languages** so don't hesitate to [start there](https://forum.cmsmadesimple.org/viewforum.php?f=73).

## Getting the core modules

CMS Made Simple tracks each core module under `modules/` as a Git submodule. Each core commit specifies the exact module revisions it needs. GitHub's automatic source archives omit the module files.

### Clone with all core modules

```sh
git clone --recurse-submodules https://github.com/cmsmadesimple/cmsmadesimple.git
cd cmsmadesimple
```

### Initialize or update an existing checkout

If you cloned without `--recurse-submodules`, the module directories may be empty. Run this command from the root of your core checkout before installing CMS Made Simple. Repeat it after pulling core changes or switching branches that use submodules.

```sh
git submodule update --init --recursive
```

Save any local module work before updating. Omit `--remote` so Git checks out the revisions recorded by core.

### Verify the checkout

```sh
git submodule status --recursive
```

A leading space means the module matches the recorded commit. A leading `-` means it needs initialization, and a leading `+` means a different commit is checked out.

## Contributing

See [CONTRIBUTING](CONTRIBUTING.md) for more information on how to contribute to CMS Made Simple.  
And have a look on our web site [Get Involved section](https://www.cmsmadesimple.org/community/get-involved/get-involved-overview).  
The Forge is undergoing neurosurgery but it is still the main place to start helping.    

Quick links : 
- [Forge](https://dev.cmsmadesimple.org/) : witness its final moments 💀 (you can tell your grand-ai-children)
- [Feature Requests](https://dev.cmsmadesimple.org/feature_request/list/6) : best place for inspiration
- [Bug Reports](https://dev.cmsmadesimple.org/bug/list/6) : some say they are unknown features 👻


## Contributors ✨

We thank all our contributors for their help and support and we acknowledge them all to the best of our knowledge in the [CONTRIBUTORS](CONTRIBUTORS.md) file.

## With a little help from our friends 🎺

We want to thank [Github](https://github.com) for their support to this project by providing us with a free Github Team account.  
We also want to thank [Linode](https://www.linode.com) for providing us with the necessary infrastructure for our needs **over the years**.
