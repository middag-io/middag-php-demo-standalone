# Changelog

All notable changes to `middag-io/demo-standalone` will be documented in this
file. release-please regenerates this file from Conventional Commits on every
release tag — manual entries below the unreleased section will be overwritten.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0-rc.6](https://github.com/middag-io/middag-php-demo-standalone/compare/v2.0.0-rc.5...v2.0.0-rc.6) (2026-12-15)


### Bug Fixes

* **help:** show no fixed password on the help page ([2f7a3d5](https://github.com/middag-io/middag-php-demo-standalone/commit/2f7a3d5fb24deb97f5e8796d8a71465927037943))


### Documentation

* describe the three targets and current facts in the READMEs ([b9f1a55](https://github.com/middag-io/middag-php-demo-standalone/commit/b9f1a557d8cbe9c957da8131bd3ebf226c35ad32))
* describe the three targets and current facts; fix(help): no fixed password ([9ca99e9](https://github.com/middag-io/middag-php-demo-standalone/commit/9ca99e99f56cd36f544c0fa3e729b0e4a8ce766c))

## [2.0.0-rc.5](https://github.com/middag-io/middag-php-demo-standalone/compare/v2.0.0-rc.4...v2.0.0-rc.5) (2026-12-14)


### Bug Fixes

* **build:** load the license rules from bin/lib, not from tests ([eed5c40](https://github.com/middag-io/middag-php-demo-standalone/commit/eed5c408a6a0595cfb2cb53ab4e36727fb98c3fe))
* **docs:** say that the worker also sends the new-ticket mail ([0c15078](https://github.com/middag-io/middag-php-demo-standalone/commit/0c15078b90626e9758271409b2b5a0f38bc10b92))
* **http:** answer 400 when a table's block key is not a map ([32977de](https://github.com/middag-io/middag-php-demo-standalone/commit/32977deadf99d13f91e9fb0bc70d2d7cbacf8175))
* **notification:** describe the queued new-ticket mail in the site script comment ([fc0fd9e](https://github.com/middag-io/middag-php-demo-standalone/commit/fc0fd9ebaf28bbdd007c2cec2b5ae9cc8c009b15))
* **notification:** prove the queued new-ticket mail on the moodle and wordpress shells ([31c8339](https://github.com/middag-io/middag-php-demo-standalone/commit/31c83394c552da489e0ab2a6129478bba916a1e9))
* **notification:** send the new-ticket mail through the async bus ([c3a58de](https://github.com/middag-io/middag-php-demo-standalone/commit/c3a58de014fb9f3c738145bf415bea640cc66dd3))
* **wordpress:** fail the personal data request when wpdb cannot read or delete a failed message ([c51bdd1](https://github.com/middag-io/middag-php-demo-standalone/commit/c51bdd1558d50cd28452ee74c6ac87cd193457d2))
* **wordpress:** register the privacy provider through a factory and cover the failure table ([370c43c](https://github.com/middag-io/middag-php-demo-standalone/commit/370c43cbf3b8da995e25249d6ce0cbf8180d849a))


### CI and tests

* **ci:** mount the WordPress site at /srv/wordpress in the web server containers ([f4f2d8c](https://github.com/middag-io/middag-php-demo-standalone/commit/f4f2d8cd13d9e8d76addc25b64b75e99c68fb355))
* **ci:** run the license test of the real ui bundle in one job ([3be469c](https://github.com/middag-io/middag-php-demo-standalone/commit/3be469c61b8cea4555b5d8fed26cdf21afec3228))
* **e2e:** keep Action Scheduler's async runner off the WordPress E2E site ([a5e8c3e](https://github.com/middag-io/middag-php-demo-standalone/commit/a5e8c3e9aaab38b113d600c38bdb14fc0e92e1fc))


### Documentation

* close the two-plugin and direct-URL points of DEMO-002 ([e7e5574](https://github.com/middag-io/middag-php-demo-standalone/commit/e7e5574d3a20133bc89563db38c86ee834cb0115))
* **e2e:** say why the two-plugin spec still skips on WordPress ([9dc9bfa](https://github.com/middag-io/middag-php-demo-standalone/commit/9dc9bfa9d11076886eddb671942d02f789af752e))
* **wordpress:** deny the adapter's directories under any uploads path on nginx ([34e36a2](https://github.com/middag-io/middag-php-demo-standalone/commit/34e36a22a8a936fa3e062e6db52e6bce5ba4eb6f))

## [2.0.0-rc.4](https://github.com/middag-io/middag-php-demo-standalone/compare/v2.0.0-rc.3...v2.0.0-rc.4) (2026-12-08)


### Features

* add the WordPress shell, the middag-helpdesk plugin over middag-io/wordpress ([0900ac0](https://github.com/middag-io/middag-php-demo-standalone/commit/0900ac09076a1b575eb2900fbbcb0e33cdf01ff2))
* build the WordPress plugin with bin/build-target wordpress ([f0fc670](https://github.com/middag-io/middag-php-demo-standalone/commit/f0fc6706c2f3685118ec4d5a2123a1cf72c65187))
* export and erase the help desk's personal data in WordPress's privacy tools ([885bdbb](https://github.com/middag-io/middag-php-demo-standalone/commit/885bdbbcba9af17eb4e4888a013417f9b429043e))
* **moodle:** add db/install.xml and the schema parity test ([916f296](https://github.com/middag-io/middag-php-demo-standalone/commit/916f29658a1d7c696569532be7d9452ac0dd1ef0))
* **moodle:** add the local_middaghelpdesk plugin shell over middag-io/moodle ([2e685dc](https://github.com/middag-io/middag-php-demo-standalone/commit/2e685dc375e25b0460039907831204c92b212a1a))
* **moodle:** add the privacy provider through the adapter delegate ([cb3a152](https://github.com/middag-io/middag-php-demo-standalone/commit/cb3a152d1df881db659397acb044e4557609d1e0))
* **moodle:** build the plugin zip with bin/build-target moodle ([9de747a](https://github.com/middag-io/middag-php-demo-standalone/commit/9de747aacf7f8ebff4515ffe2257ac9b15664d04))
* **moodle:** declare the help-desk capabilities and the access tests ([1157b15](https://github.com/middag-io/middag-php-demo-standalone/commit/1157b15aaefaba90b1b1e0726817bb9b1778ed2b))
* **moodle:** keep the user ids a privacy request reads and drop the table prefix ([2a3c124](https://github.com/middag-io/middag-php-demo-standalone/commit/2a3c1245590af04d4a0be109facc66818d7e53f2))
* send the page's csrfToken on every Inertia request of the ui ([03dd21e](https://github.com/middag-io/middag-php-demo-standalone/commit/03dd21eab21b10e136db3cd08c13e27317a28266))
* **ui:** build the host-neutral bundle the plugin shells load ([0fccae7](https://github.com/middag-io/middag-php-demo-standalone/commit/0fccae777dbdb4911b23f414214e077ad1709ac0))


### Bug Fixes

* a ticket's comment feed holds only that ticket's comments ([13b8f15](https://github.com/middag-io/middag-php-demo-standalone/commit/13b8f15d2427edbab565d85b0b766d9be5fba2df))
* build the WordPress admin URLs so page always names the plugin screen ([89d8877](https://github.com/middag-io/middag-php-demo-standalone/commit/89d88775a65f711112bb97b0f0ba662fbd8fc70d))
* call the held-capabilities closure through its property ([bcd74f8](https://github.com/middag-io/middag-php-demo-standalone/commit/bcd74f832b0ac324dffc2e15b9b96cf0d99f1825))
* check for Action Scheduler before the activation creates anything ([c8b40f4](https://github.com/middag-io/middag-php-demo-standalone/commit/c8b40f451fb711e2f681ff690793c6b6b33728c4))
* **ci:** call the WP-CLI on the PATH, not the script's own wp function ([1a1c3cb](https://github.com/middag-io/middag-php-demo-standalone/commit/1a1c3cb824492af87cd492eea057bf42cb2ffbce))
* **ci:** turn mail off on the WordPress E2E site, as on the Moodle one ([fabf4e4](https://github.com/middag-io/middag-php-demo-standalone/commit/fabf4e41a930c28c9eed0467e81de1f01d777210))
* delete the attachment files of the protected store when the WordPress plugin is uninstalled ([4770908](https://github.com/middag-io/middag-php-demo-standalone/commit/477090869aa91dd9c3ef8bee3c248e3581df9dc4))
* delete the Moodle plugin's files from moodledata on uninstall ([6f05c4e](https://github.com/middag-io/middag-php-demo-standalone/commit/6f05c4e0db37199d7b6c10352eddc7d4f81d12d7))
* delete the ticket summaries before the erasure's transaction and build the privacy provider inside WordPress's filters ([44c90c5](https://github.com/middag-io/middag-php-demo-standalone/commit/44c90c597930aed439572c8a686bd7f62301c6d9))
* delete the ticket summaries before the Moodle privacy transaction ([0313ee9](https://github.com/middag-io/middag-php-demo-standalone/commit/0313ee9bf67d7ba09600a8bc7a1c4346493bfc5b))
* delete the ticket summaries on uninstall, in the store the kernel's options name ([6042dfa](https://github.com/middag-io/middag-php-demo-standalone/commit/6042dfa5cd289f4465c00ebc6fdb3b68c75f7c54))
* **deps:** require @middag-io/react ^0.59.0 ([442b618](https://github.com/middag-io/middag-php-demo-standalone/commit/442b6186c8c4486a1d2087567f45b7e299e5859b))
* **deps:** require middag-io/framework ^2.0.0-rc.17 and middag-io/moodle ^2.0.0-rc.18 ([d6b6eaf](https://github.com/middag-io/middag-php-demo-standalone/commit/d6b6eaf0228629ae310b3675c5f75cc534148a5a))
* **deps:** require middag-io/framework ^2.0.0-rc.18 ([76c7206](https://github.com/middag-io/middag-php-demo-standalone/commit/76c72062772d0b0bc1a1b7ccdbc8b3a84cacd4e0))
* **deps:** require middag-io/framework ^2.0.0-rc.23 and middag-io/ui ^2.0.0-rc.9 ([ea91be5](https://github.com/middag-io/middag-php-demo-standalone/commit/ea91be5293b02c9d59305664b3782c3e653fc67f))
* **deps:** require middag-io/framework 2.0.0-rc.20 ([a1e6193](https://github.com/middag-io/middag-php-demo-standalone/commit/a1e619380af4ffbf082cd3e089421efdf6052b9a))
* **deps:** require middag-io/framework 2.0.0-rc.20 in the shells ([2221560](https://github.com/middag-io/middag-php-demo-standalone/commit/2221560ecb4e84290cfab08d22e57c34351002ca))
* **deps:** require middag-io/framework 2.0.0-rc.21 ([800a345](https://github.com/middag-io/middag-php-demo-standalone/commit/800a345c2f777431991c898e2a3a01065636139d))
* **deps:** require middag-io/framework 2.0.0-rc.22 and middag-io/wordpress 2.0.0-rc.12 ([f6c7ce1](https://github.com/middag-io/middag-php-demo-standalone/commit/f6c7ce1f0a7a5ce469b2d869d1f260459be1f72a))
* **deps:** require middag-io/framework rc.14 and middag-io/moodle rc.16 for the moodle shell ([9450984](https://github.com/middag-io/middag-php-demo-standalone/commit/9450984fbea596b48e6e5dda48964de908f05fa7))
* **deps:** require middag-io/framework rc.15 and middag-io/moodle rc.17 ([b2509a2](https://github.com/middag-io/middag-php-demo-standalone/commit/b2509a2d3308d83273dd4d8560244064b61262d5))
* **deps:** require middag-io/moodle ^2.0.0-rc.19 ([1f50302](https://github.com/middag-io/middag-php-demo-standalone/commit/1f5030243efa73b0c8578166a1c97386cf41fa79))
* **deps:** require middag-io/moodle ^2.0.0-rc.21 ([5cd956b](https://github.com/middag-io/middag-php-demo-standalone/commit/5cd956bce6f8ff23ba551b2e21d41724fc1ed1e3))
* **deps:** require middag-io/moodle 2.0.0-rc.20 ([a4913d0](https://github.com/middag-io/middag-php-demo-standalone/commit/a4913d01c2a77da490e4001b2bd3335698b4d917))
* **deps:** require middag-io/wordpress ^2.0.0-rc.13 ([a1ac94c](https://github.com/middag-io/middag-php-demo-standalone/commit/a1ac94ce22b1bfc2bce979aeaaff7115277ae78d))
* **deps:** require middag-io/wordpress 2.0.0-rc.11 for the WordPress shell ([a369ba5](https://github.com/middag-io/middag-php-demo-standalone/commit/a369ba5ea3d51699a9e18a1f908795b8d778ba28))
* encode the WordPress route argument the way the canonical admin URL does ([2722355](https://github.com/middag-io/middag-php-demo-standalone/commit/2722355b8d4b9c3daf9657a922344115beb15488))
* every URL the help desk emits comes from the router ([974f0d4](https://github.com/middag-io/middag-php-demo-standalone/commit/974f0d48ef1c8c0da070ba30acbf2525fae522b3))
* give the Moodle failure table the availableat column the failure transport reads ([c525305](https://github.com/middag-io/middag-php-demo-standalone/commit/c525305ff7dedd5e66a70e182cc4409f68f75e0a))
* give the Moodle page a URL that holds the table state of the query ([24db3f0](https://github.com/middag-io/middag-php-demo-standalone/commit/24db3f06f4286ba4ad6ce9c62e70c39f0687bd90))
* hand the ui WordPress's logout URL without the HTML escape ([c00a596](https://github.com/middag-io/middag-php-demo-standalone/commit/c00a59690ea64cb9a84c9a2f1f63393713e6afd2))
* keep the agent's site user when the panel saves it ([038549a](https://github.com/middag-io/middag-php-demo-standalone/commit/038549a05ef4c78764660234a5261c402df82cee))
* keep the Moodle host strings source out of the artifact ([a5135cb](https://github.com/middag-io/middag-php-demo-standalone/commit/a5135cbd4bdb90ac809de4bd19c5481c77d5c6c8))
* keep the slashes of the route argument readable in admin URLs ([8b01d46](https://github.com/middag-io/middag-php-demo-standalone/commit/8b01d46d5c4c9efb4e2d491172bc3331a289320a))
* leave the routes a host does not serve out of the app navigation ([3fdc2fc](https://github.com/middag-io/middag-php-demo-standalone/commit/3fdc2fc40e3fd70c91c09bdf9489ab6340529b3e))
* list the ui stylesheet in the manifest entry the host shells read ([a45fa1e](https://github.com/middag-io/middag-php-demo-standalone/commit/a45fa1eac55a1e429eef8dafe06ec22cf424896c))
* load the ui stylesheet in the host page head on Moodle and WordPress ([482ffe9](https://github.com/middag-io/middag-php-demo-standalone/commit/482ffe9264e93fe314aca50f2b57507952f08e5e))
* **moodle:** ask the user's capabilities only when the navigation is built ([c193e0c](https://github.com/middag-io/middag-php-demo-standalone/commit/c193e0cae4e6170965bbf3d397dff7e8392d33b6))
* **moodle:** bind the ports the help-desk composition needs to compile ([9a2cd2a](https://github.com/middag-io/middag-php-demo-standalone/commit/9a2cd2ac1cce4a04a8da941adc5a9f7142741733))
* **moodle:** clear the agent's identity, the tags and the failed messages on a privacy delete ([64a92da](https://github.com/middag-io/middag-php-demo-standalone/commit/64a92da4b34d52dedc6d44fd74f96339e0c67c15))
* **moodle:** delete only the user's failed messages and the tags no other ticket carries ([3058ef8](https://github.com/middag-io/middag-php-demo-standalone/commit/3058ef8cf5b611618962707366fac02ace1ec3ed))
* **moodle:** leave no quoted subject behind a privacy delete ([9e5e481](https://github.com/middag-io/middag-php-demo-standalone/commit/9e5e481058f8a0fcf7e35f944b00148c4eb1ada0))
* **moodle:** leave the shared props to the adapter and give it the app navigation ([6cb46d9](https://github.com/middag-io/middag-php-demo-standalone/commit/6cb46d914d788b3cc4078f0be67f4ec8f381d92c))
* **moodle:** own a failed message by its last user stamp and a decimal id only ([18e2e25](https://github.com/middag-io/middag-php-demo-standalone/commit/18e2e255bb24e3ac67ebba22059568857469aea2))
* **moodle:** tie a failed message to every user its stamps name and read ids as the adapter does ([6b34a5a](https://github.com/middag-io/middag-php-demo-standalone/commit/6b34a5a55b5381baf759c7c3c06779952d6540b4))
* read the queue and roster table state under the block key ([5cf103c](https://github.com/middag-io/middag-php-demo-standalone/commit/5cf103c7f4917cf880e5aaf4be26cf64dc5032bf))
* remove the plugin's session rows on uninstall ([b8f3f9a](https://github.com/middag-io/middag-php-demo-standalone/commit/b8f3f9aeb6320a190bb923e2ef7cf3b8f2092333))
* require helpdesk:supervise on the parity page ([dd7a5cf](https://github.com/middag-io/middag-php-demo-standalone/commit/dd7a5cf2e81ed6cc7cf43ee4ff2020902490ebe0))
* send the CSRF token of the ui to the page's own origin only ([5483a7b](https://github.com/middag-io/middag-php-demo-standalone/commit/5483a7b3b5a7a09bc8bfb1e327c385b48807c34e))
* serve the standalone error page and assets under the request's base path ([7129cc4](https://github.com/middag-io/middag-php-demo-standalone/commit/7129cc45de7501363920d3463c68213d5a7bcd85))
* ship the WordPress readme with the license of the plugin header ([32c4565](https://github.com/middag-io/middag-php-demo-standalone/commit/32c456536909e14de8d51ac6e3425bb71ae0cfd5))
* store attachments under their token with the .bin extension ([273de61](https://github.com/middag-io/middag-php-demo-standalone/commit/273de619bfa1cdb730bc7b0ff83530983fca80f4))


### Refactoring

* **moodle:** pass the facade base to MoodleBootstrap and drop the config resolver override ([57a50d3](https://github.com/middag-io/middag-php-demo-standalone/commit/57a50d39312a48a6191a2116f046cc667962965c))


### Documentation

* call the consuming application a plugin ([db25bc6](https://github.com/middag-io/middag-php-demo-standalone/commit/db25bc6bc4e1e3199f708a59deb4f02c6bd6331a))
* document the WordPress shell and its place in the three targets ([8e4a0ca](https://github.com/middag-io/middag-php-demo-standalone/commit/8e4a0cacb1af534d5e396f97da51af5d5dda264e))
* **moodle:** record the moodle shell rows and write its readme ([0222ea6](https://github.com/middag-io/middag-php-demo-standalone/commit/0222ea6a10fff9739cfb1b942e19277a362ae4bb))
* record the WordPress personal data provider in DEMO-001 and DEMO-002 ([0eaf800](https://github.com/middag-io/middag-php-demo-standalone/commit/0eaf8001c4a3a66d47c3650931cd8be920cc7457))
* regenerate COVERAGE.md from middag-io/framework 2.0.0-rc.22 ([2188ee8](https://github.com/middag-io/middag-php-demo-standalone/commit/2188ee83f300e98a194d9ea3a4d55b1f089569a8))
* state that the WordPress activation step is idempotent ([09acd3c](https://github.com/middag-io/middag-php-demo-standalone/commit/09acd3c323fbd72368c51551db51d32c4c4e7f6b))
* state the unlocked check of TagRepository::deleteUnused() ([e1e22bb](https://github.com/middag-io/middag-php-demo-standalone/commit/e1e22bbebc56e21a8da72b15f6cc8fcd6895944b))

## [2.0.0-rc.3](https://github.com/middag-io/middag-php-demo-standalone/compare/v2.0.0-rc.2...v2.0.0-rc.3) (2026-12-06)


### Features

* add an hourly stale-ticket reminder to the scheduler ([feca782](https://github.com/middag-io/middag-php-demo-standalone/commit/feca782eb201fda809161dd74617ec90c48e378d))
* add ticket, comment, attachment and tag repositories over their models ([643068c](https://github.com/middag-io/middag-php-demo-standalone/commit/643068c7a072662f6223f6aebdbb500e387f2931))
* build the new-ticket mail notifier lazily again ([42f0edb](https://github.com/middag-io/middag-php-demo-standalone/commit/42f0edbddec897a500f86a3a1934b286fe0ed7f9))
* build the standalone artifact with bin/build-target ([0395721](https://github.com/middag-io/middag-php-demo-standalone/commit/039572113886d70668c8036652afe9ec7bdbd1dc))
* comment form on the ticket Activity tab ([a972fee](https://github.com/middag-io/middag-php-demo-standalone/commit/a972fee9b4f256f0ad03fb64ba983752598dd382))
* dispatch a TicketCreated domain event and mail from an event listener ([2f882c5](https://github.com/middag-io/middag-php-demo-standalone/commit/2f882c599ea087f99a8be059467b03e8e02a6c45))
* exclude the entity-typed models from discovery ([3528e4f](https://github.com/middag-io/middag-php-demo-standalone/commit/3528e4f4ed7091a3c8545d4eebde1b82182baf5e))
* give the models hidden attributes, a global scope and a cancelable saving guard ([3d16f0b](https://github.com/middag-io/middag-php-demo-standalone/commit/3d16f0b1e3056ccb1e6ab9583dded11fbafd83b8))
* load .env.test under APP_ENV=test in Symfony's file order ([74b7f43](https://github.com/middag-io/middag-php-demo-standalone/commit/74b7f438fd0edd6a9ac7d604c4e787de46c506e5))
* map the queue query string and the attachment upload with Symfony attributes ([69b01f3](https://github.com/middag-io/middag-php-demo-standalone/commit/69b01f33035cc33b95709e4b9bfcdc367161ea6c))
* send the escalation of a deleted ticket to the failure transport ([60ebde9](https://github.com/middag-io/middag-php-demo-standalone/commit/60ebde923eabf92af54e255c7645d4889678a94c))
* ship LICENSE, NOTICE and the license texts in the artifact ([5946b71](https://github.com/middag-io/middag-php-demo-standalone/commit/5946b717648cbd910993db452dab41750a35bd6d))
* show the entity types on the parity page and the component in the debug bar ([46ac448](https://github.com/middag-io/middag-php-demo-standalone/commit/46ac448757e0117a8e88c359a1e39f8dd4e6797f))
* ticket comment route, flash list on escalated create, flash toasts in the host bundle ([8f0f5b9](https://github.com/middag-io/middag-php-demo-standalone/commit/8f0f5b917abb6dabb283f44293f947d312033da9))
* translate ticket messages with trans() and has() and cache the SLA options ([df853be](https://github.com/middag-io/middag-php-demo-standalone/commit/df853bec13ed18df930f53d302d7bcd239141b8d))


### Bug Fixes

* a refused escalation comment rolls the claim back ([75cf744](https://github.com/middag-io/middag-php-demo-standalone/commit/75cf744c7494ad1eb53efd7b962ec549a4295ca6))
* bound the docker worker by time and memory and restart it ([97ddaa9](https://github.com/middag-io/middag-php-demo-standalone/commit/97ddaa9344c4e00590bdf063c4e3dd3bf6bb0d4e))
* claim the escalation mark through the ticket query builder ([0ae5f74](https://github.com/middag-io/middag-php-demo-standalone/commit/0ae5f746f3867363ecff8ba61a8244df2b791b74))
* claim the escalation mark with a conditional update ([dfde00b](https://github.com/middag-io/middag-php-demo-standalone/commit/dfde00b216a1e66965484c62d152c341323c03ce))
* consume the IP login limiter before the email one ([876cb2c](https://github.com/middag-io/middag-php-demo-standalone/commit/876cb2c982561a33e43a79e5f61e2c9951c93a6f))
* debit the login throttle before the password check, under a lock ([aa43d0c](https://github.com/middag-io/middag-php-demo-standalone/commit/aa43d0c27403c3682b2762dc2e58c4ee04656ca2))
* **deps:** require middag-io/framework ^2.0.0-rc.13 ([106596a](https://github.com/middag-io/middag-php-demo-standalone/commit/106596aedded244c8e05d15a759c9971274c90bd))
* escalate a breached SLA once even after the escalation on creation ([aa7e0bf](https://github.com/middag-io/middag-php-demo-standalone/commit/aa7e0bf78029ac5fdda2d264e5a59546a1622bde))
* escalate a breached ticket once, also under retry ([941bf9c](https://github.com/middag-io/middag-php-demo-standalone/commit/941bf9c86c6102bc47e242198d1935d0a1eed15c))
* fail the ticket commands when the saving guard refuses the write ([b929573](https://github.com/middag-io/middag-php-demo-standalone/commit/b929573b64732e3319a897d491c2a80b0504227d))
* generate the seeded password, refuse seed:demo without debug and bound the login input by the form ([9588aa0](https://github.com/middag-io/middag-php-demo-standalone/commit/9588aa0ef7cda6d048397e8fc23be785b6960df4))
* invoke the composition closure explicitly in the standalone entries ([d1475b2](https://github.com/middag-io/middag-php-demo-standalone/commit/d1475b20271477974e3485044ac5a47cab34328d))
* keep a mark claimed after the read instead of failing the stale store ([29cce53](https://github.com/middag-io/middag-php-demo-standalone/commit/29cce53c3ca8ef8690424bda03026daec95f3da7))
* keep the fields the models hid out of the entity JSON ([cabb4d2](https://github.com/middag-io/middag-php-demo-standalone/commit/cabb4d25a202bbb0a744cf1d7a70a7ee6370a499))
* keep the login dummy hash in the app cache ([7a69ae7](https://github.com/middag-io/middag-php-demo-standalone/commit/7a69ae7b634f7f574933cc84cdb4a012249a75d9))
* load the artifact's own vendor from the standalone entries ([dd1c15a](https://github.com/middag-io/middag-php-demo-standalone/commit/dd1c15af45670569eb9525766f0d8576db93079f))
* locate the help-desk catalogue next to the domain sources ([9ea3541](https://github.com/middag-io/middag-php-demo-standalone/commit/9ea354183190fbb82ff65ead106704c3b1e9f14b))
* mark the upload scope #[Exclude] like the other model classes ([0d9fdd0](https://github.com/middag-io/middag-php-demo-standalone/commit/0d9fdd07bf2d3bce0385e11503983388356e6655))
* read a bare license identifier line inside a block comment ([1b2b75e](https://github.com/middag-io/middag-php-demo-standalone/commit/1b2b75e45a09899db0fc361d0500a4998f3d64d4))
* read license headers after a byte order mark, indented or in one-line block comments ([59c3980](https://github.com/middag-io/middag-php-demo-standalone/commit/59c398074af245ddf725d21819de1f6249db1af3))
* read license headers in the plugin header, after a boilerplate and with CRLF, and fail the build on an id with no text ([89aba86](https://github.com/middag-io/middag-php-demo-standalone/commit/89aba869b308aff4dfed61d54a1bb8582fc33c1b))
* read the escalation mark again inside the transaction ([d02e96f](https://github.com/middag-io/middag-php-demo-standalone/commit/d02e96f76d6393674faeb8c3749c08bf0a1fcc3c))
* refuse a repository write the model cannot fill instead of dropping it ([c0661b7](https://github.com/middag-io/middag-php-demo-standalone/commit/c0661b72cef85e0a14d3820edc07b8c7d7f94667))
* require the access capability on the ui contract routes ([f043371](https://github.com/middag-io/middag-php-demo-standalone/commit/f0433712cccaaf1dbd4179f9b64438d31276bd48))
* roll the escalation back when the ticket save is refused ([8c671c7](https://github.com/middag-io/middag-php-demo-standalone/commit/8c671c7026d14612b64f28b976f84859692764dc))
* run the stale-ticket reminder daily, as DEMO-001 states ([a1aedfe](https://github.com/middag-io/middag-php-demo-standalone/commit/a1aedfe6e0df75811660c542113ba36216ceb7dc))
* SLA escalation writes its mark on the read inside the transaction ([f39a04d](https://github.com/middag-io/middag-php-demo-standalone/commit/f39a04db4bfac6212128ac7742aacd036917c098))
* the artifact entries fail without their own vendor instead of loading one outside ([71f0918](https://github.com/middag-io/middag-php-demo-standalone/commit/71f09180c4bb82f77fa23b507118a57575c0cabc))
* use catalogue ids that match the host string id format ([a2b02bb](https://github.com/middag-io/middag-php-demo-standalone/commit/a2b02bbc26cf4229fcef72151e100f32046e5bcd))


### Refactoring

* build the new-ticket mail notifier lazily ([b57572e](https://github.com/middag-io/middag-php-demo-standalone/commit/b57572e49e69a5e888235e119b65e52cec4a6421))
* compose the help desk with StandaloneApp, split into domain/ and shells/standalone ([566c889](https://github.com/middag-io/middag-php-demo-standalone/commit/566c889896cbcdf0d1fcfb2cf49c76a78e602f28))
* keep the new-ticket mail listener free of test state ([39db083](https://github.com/middag-io/middag-php-demo-standalone/commit/39db0835ebdce62cd5d3e880e41973a9fa4a5687))
* let discovery fill the entity type registry from the models' #[EntityType] ([e1aa84d](https://github.com/middag-io/middag-php-demo-standalone/commit/e1aa84d776154d41e264dff3693144b878631406))
* move the Inertia shared props into a domain provider service ([be7cb93](https://github.com/middag-io/middag-php-demo-standalone/commit/be7cb93c99b1fb0cd2b9a661a0fb8a73921b33aa))
* name caught exceptions after their type ([64e1a91](https://github.com/middag-io/middag-php-demo-standalone/commit/64e1a91340737c3a5a46589f59c98947a804bd80))
* reach tickets, comments, attachments and tags only through repositories ([53bf828](https://github.com/middag-io/middag-php-demo-standalone/commit/53bf828dddcb1d52a003d79da424ccb5419b9ad9))
* read granted capabilities through the checker port and call the field mapper as a closure ([80e5812](https://github.com/middag-io/middag-php-demo-standalone/commit/80e581207ef1f3a53eaf05037625c296fa6f3e82))
* reduce app.php to the one composition call with security headers ([ecaa143](https://github.com/middag-io/middag-php-demo-standalone/commit/ecaa1437b8bd840052ecab71016ea48a46ece6ef))
* register the ticket hooks as a hook register listed by HelpdeskModule ([21545d6](https://github.com/middag-io/middag-php-demo-standalone/commit/21545d64bf4e8fec0cd70b116ba8aaa01264e9b0))
* split the parity count into two named repository methods ([4f65fa9](https://github.com/middag-io/middag-php-demo-standalone/commit/4f65fa97c24e80db0ca79c32eb52e2fa88a7f6b7))
* use the composition's authenticator, URL generator and port defaults in the standalone shell ([51e0d81](https://github.com/middag-io/middag-php-demo-standalone/commit/51e0d81ecb3488e7076d1d6acb1aa7f43f64630e))


### Documentation

* describe the stale-ticket reminder as daily ([6c947d7](https://github.com/middag-io/middag-php-demo-standalone/commit/6c947d77ac712122d96a73714a39a91fea4585bb))
* describe what CleanLogsHandler does ([2218756](https://github.com/middag-io/middag-php-demo-standalone/commit/22187560f5bb1eefebad231e24a21c0551bf5055))
* drop references to the removed manual bootstrap ([6e3e3aa](https://github.com/middag-io/middag-php-demo-standalone/commit/6e3e3aa71276be0704ff4f088a8b7390876d06bd))
* fix the Docker paths, user table and worker transports ([a390bcd](https://github.com/middag-io/middag-php-demo-standalone/commit/a390bcd905c284ba46c7c8e2044fe9ed7a61715a))
* name the license of each folder in NOTICE ([468e989](https://github.com/middag-io/middag-php-demo-standalone/commit/468e98983c79cf393b1133102d1bc1e246a143eb))
* regenerate COVERAGE.md for framework rc.13 ([d10860b](https://github.com/middag-io/middag-php-demo-standalone/commit/d10860b9513f16c78cb668e2958309c62d358806))
* state why the standalone shell owns its user table ([ea8f8c3](https://github.com/middag-io/middag-php-demo-standalone/commit/ea8f8c3d45df19cf2421c71bdc0a31b290509db7))

## [2.0.0-rc.2](https://github.com/middag-io/middag-php-demo-standalone/compare/v2.0.0-rc.1...v2.0.0-rc.2) (2026-12-03)


### Features

* run on middag-io/ui 2.0.0-rc.5 and middag-io/framework 2.0.0-rc.7 ([54b5944](https://github.com/middag-io/middag-php-demo-standalone/commit/54b5944d6f3c0093010f5b410bd615dba3383710))


### Documentation

* add UPGRADING.md with the clean cut at 2.0.0 ([8f9f4d4](https://github.com/middag-io/middag-php-demo-standalone/commit/8f9f4d4e87d4e4b74f53c7efb3dfb2027d4e0156))

## [2.0.0-rc.1](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.7.0...v2.0.0-rc.1) (2026-12-02)


### Features

* build on middag-io/framework 2.0.0-rc.4 ([c3f6a81](https://github.com/middag-io/middag-php-demo-standalone/commit/c3f6a8104897eefdbc4bff4d29a0e7469a698a1b))
* build on middag-io/framework and middag-io/ui 2.0.0-rc.2 ([4a69a63](https://github.com/middag-io/middag-php-demo-standalone/commit/4a69a63815cf3367e1aafd69c9472158d0d864ad))
* build on middag-io/ui 2.0.0-rc.3 ([070097a](https://github.com/middag-io/middag-php-demo-standalone/commit/070097afc0619a3ca8ef591c4bafaef4ffd9210c))
* build the UI on @middag-io/react 0.52.0 ([b2f95e3](https://github.com/middag-io/middag-php-demo-standalone/commit/b2f95e3fee4d992d98753eef1a85c15f8da8fe7e))


### Documentation

* add the NOTICE file and the maintenance section ([215a652](https://github.com/middag-io/middag-php-demo-standalone/commit/215a652d92c9921f7d21bd35e0ae4cf1b2a535f7))
* list the 2.0 requirements in the README ([4408caa](https://github.com/middag-io/middag-php-demo-standalone/commit/4408caa1ce8150004e979c309c88285d5e510c98))
* say where upgrade notes start ([0e8a594](https://github.com/middag-io/middag-php-demo-standalone/commit/0e8a5947dd2cae850fa5513ce1a8350feb852341))


### Miscellaneous

* cut the first 2.0 release candidate ([72b7b78](https://github.com/middag-io/middag-php-demo-standalone/commit/72b7b785a300319ab7a2e62c268d4f02e0440a3b))

## [0.7.0](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.6.0...v0.7.0) (2026-11-24)


### Features

* require @middag-io/react 0.51 ([314cb58](https://github.com/middag-io/middag-php-demo-standalone/commit/314cb58f7ba9214c30fe673f404b3afa9ba1180f))


### Bug Fixes

* resolve @middag-io/react 0.51.1 in the UI lockfile ([8037c22](https://github.com/middag-io/middag-php-demo-standalone/commit/8037c2244d63de4f4c9a47bbf36f12fec7a25391))

### Consumer impact

Rebuild the UI bundle: it now resolves `@middag-io/react` 0.51 (UI contract 1.14). No PHP API change.

## [0.6.0](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.8...v0.6.0) (2026-11-24)


### Features

* support PHP 8.6 ([c80a183](https://github.com/middag-io/middag-php-demo-standalone/commit/c80a1833cb0648629840f8570cafdb6de951e6a7))

### Consumer impact

None; PHP 8.6 is now tested.

## [0.5.8](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.7...v0.5.8) (2026-11-23)


### Features

* adopt ui 1.14 contracts in the demo ([c8fa5c1](https://github.com/middag-io/middag-php-demo-standalone/commit/c8fa5c1807c162d17549a4cffb68271a212495ca))


### Documentation

* match the README ranges to framework 1.22, ui 1.13 and react 0.48 ([6ab78ee](https://github.com/middag-io/middag-php-demo-standalone/commit/6ab78ee5d1ffed1aae5cdbb16f870a537ed72176))

### Consumer impact

- Runs on `middag-io/ui` 1.14.0 and `middag-io/framework` 1.24.0 (floors `^1.14` and `^1.24`).
- The demo navigation registry follows the ui 1.14 `NavigationRegistryInterface` (Translatable labels, styling fields, external `href` on items), checked by a parameter-parity test.
- Validation errors in the 422 body and the flashed `errors` prop carry the structured `FieldMessage` shape; `params` appears only when non-empty.
- The coverage map drops the removed `PageResources`, `PageResourcesInterface`, `Branding` and `IndexIntrospectionInterface`.

## [0.5.7](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.6...v0.5.7) (2026-11-23)


### Features

* adopt the ui 1.13 shared props, navigation tree and envelope v2 ([cb40539](https://github.com/middag-io/middag-php-demo-standalone/commit/cb4053940a7379e1be2b9a01b344279ba4da01c2))


### Documentation

* match the README ranges and the demo support rule ([32a1da3](https://github.com/middag-io/middag-php-demo-standalone/commit/32a1da377e8542bb6a7a94c64dae001fb5dfc667))

### Consumer impact

No consumer impact: the demo is a harness. It now requires `middag-io/ui` ^1.13, `middag-io/framework` ^1.22 and `@middag-io/react` ^0.48.0.

## [0.5.6](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.5...v0.5.6) (2026-11-23)


### Refactoring

* feed form panels from ui form schema nodes ([c4ff5ad](https://github.com/middag-io/middag-php-demo-standalone/commit/c4ff5ad3f156c2b3aa119966c7c87f9fc5ad3a22))
* pass framework form nodes straight to formPanel ([1c1ea6f](https://github.com/middag-io/middag-php-demo-standalone/commit/1c1ea6faa4810cd41ce7c4cfaccc8fb453016ab3))


### Documentation

* align SECURITY.md with the uniform security policy ([ccbb387](https://github.com/middag-io/middag-php-demo-standalone/commit/ccbb38715d61185883552b7963a3c19823ff8189))
* apply the version-family support policy ([f1c19ad](https://github.com/middag-io/middag-php-demo-standalone/commit/f1c19ad42abe50b790f1d739405ce608f8623e2a))
* regenerate COVERAGE.md for framework 1.21 and ui 1.11 ([42884f8](https://github.com/middag-io/middag-php-demo-standalone/commit/42884f8b4dec764defb8b0cbfe349ebef0c40a72))

### Consumer impact

No consumer impact: the demo is a harness. It now requires `middag-io/framework` ^1.21 and `middag-io/ui` ^1.11 and feeds `formPanel()` with the framework form nodes directly.

## [0.5.5](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.4...v0.5.5) (2026-11-22)


### Documentation

* describe internal references without naming private repositories ([3e98e8b](https://github.com/middag-io/middag-php-demo-standalone/commit/3e98e8b81d06b7048922e95ac1e4be71e476399c))


### Consumer impact

No consumer impact: documentation-only release.

## [0.5.4](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.3...v0.5.4) (2026-11-16)


### Features

* **auth:** seed an agent login without the supervisor capability ([dc599e7](https://github.com/middag-io/middag-php-demo-standalone/commit/dc599e713d77e60d2fca832109ebfcceeaf74f6f))
* build the agents index page with the ui CrudBuilder ([f742656](https://github.com/middag-io/middag-php-demo-standalone/commit/f7426565a8e69d3a8153ddc574547376955758ab))
* **form:** lay out the ticket form in sections and groups ([7901ff5](https://github.com/middag-io/middag-php-demo-standalone/commit/7901ff555800413a06d213d6aa57df7e894068c2))
* **mail:** read the captured outbox over a fault-mode route ([4a86a85](https://github.com/middag-io/middag-php-demo-standalone/commit/4a86a85a6aa8d2f26b5cf08c77e450a76944f096))
* **tickets:** upload, attach and download ticket attachments ([39518fb](https://github.com/middag-io/middag-php-demo-standalone/commit/39518fbdcb5aee8bc9d53053274c285f431463d4))
* **ui:** edit agents in the editable side panel ([e815800](https://github.com/middag-io/middag-php-demo-standalone/commit/e81580075a1b7cf43c60380f522d74f99e0cc664))


### Bug Fixes

* **agents:** keep supervisor-only fields out of non-supervisor rows ([b987462](https://github.com/middag-io/middag-php-demo-standalone/commit/b987462a622cfa9c6b17a063ae33dcd3d44ae7e1))
* **attachments:** bind a pending upload to the user who made it ([17979d9](https://github.com/middag-io/middag-php-demo-standalone/commit/17979d9199cc6a60e944b4aff5e96575fde79a6b))
* **attachments:** cap the attached files per ticket ([f1517b2](https://github.com/middag-io/middag-php-demo-standalone/commit/f1517b28a332a2a7d0d89e5be9b8567d3127ebcb))
* **attachments:** expire pending uploads and cap them per user ([7adea80](https://github.com/middag-io/middag-php-demo-standalone/commit/7adea80bac9969b7dbe38a0fd8a3ba66c359b7c8))
* **attachments:** let the uploader download their own pending file ([b2de42d](https://github.com/middag-io/middag-php-demo-standalone/commit/b2de42d941e3b223667b01c68577761794a71aa2))
* **attachments:** serve only attached files on download ([4240254](https://github.com/middag-io/middag-php-demo-standalone/commit/4240254034e4d654f7aca4c0eb9bd841e1e83311))
* **docker:** migrate an existing database on every web boot ([cd1709d](https://github.com/middag-io/middag-php-demo-standalone/commit/cd1709d0b06b54843c80c5fc39318e4546028c4f))
* **docker:** pass the GitHub Packages token to compose builds ([0bdaa10](https://github.com/middag-io/middag-php-demo-standalone/commit/0bdaa10b8658510d673c18fb131142f87082dc23))


### Documentation

* align DOCKER.md with the image ([103f356](https://github.com/middag-io/middag-php-demo-standalone/commit/103f35618b48966da8e6ee5667e1291d2d3884b1))
* **coverage:** record CrudBuilder as covered by the agents index ([8e2ff89](https://github.com/middag-io/middag-php-demo-standalone/commit/8e2ff8975d60d625fade3db80d55b454fe05612a))
* **coverage:** record the ui 1.9.0 poll API and the new minimums ([c690ad1](https://github.com/middag-io/middag-php-demo-standalone/commit/c690ad154d6530593c19753d9211777fe776bfc6))
* **coverage:** regenerate the coverage map for this batch ([72255b1](https://github.com/middag-io/middag-php-demo-standalone/commit/72255b1cae303972a208a0aa2bafda8efecd350a))
* point security reports to security@middag.io ([cb66087](https://github.com/middag-io/middag-php-demo-standalone/commit/cb660878b269e8cc541a955f5d11464e2fd993cc))
* **readme:** state requirements, help channels and the internal surface ([96d3c6d](https://github.com/middag-io/middag-php-demo-standalone/commit/96d3c6d46ebeec1084a2cf6559216e9694f2581d))

## [0.5.3](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.2...v0.5.3) (2026-11-16)


### Features

* build the HTTP kernel and the forms through framework 1.20 seams ([c2fd5c0](https://github.com/middag-io/middag-php-demo-standalone/commit/c2fd5c04261ee0fb6a396b6860eaf97c0d16ff42))
* **deps:** bump middag-io/framework to ^1.15 and ui to ^1.6 ([b15ede2](https://github.com/middag-io/middag-php-demo-standalone/commit/b15ede2af1fced39e0d31c8366c1a52803b17c02))
* **deps:** raise the platform to PHP 8.3 and Symfony 7.4 or 8.1 ([e69637a](https://github.com/middag-io/middag-php-demo-standalone/commit/e69637a046471af2516842d60cd02b359e42b6dd))
* exercise the framework bus, runtime, mail, files and schema seams ([8e3c747](https://github.com/middag-io/middag-php-demo-standalone/commit/8e3c74776ce2a7c2878d26087e666b003fbc94f0))
* exercise the framework HTTP, security and error seams ([fe14efa](https://github.com/middag-io/middag-php-demo-standalone/commit/fe14efa740e8d755e3e455cea01b215dbc7c4194))
* exercise the framework kernel and logging seams ([377758a](https://github.com/middag-io/middag-php-demo-standalone/commit/377758adbc365047570fd581ff042e30cc237659))
* exercise the framework persistence relations and entity types ([c571b25](https://github.com/middag-io/middag-php-demo-standalone/commit/c571b257642834702c71ed02bc67977f4f0b262b))
* exercise the ui page, action, navigation and table seams ([248a9ca](https://github.com/middag-io/middag-php-demo-standalone/commit/248a9ca0940b8cfbe5cf439a415b1311094e5171))
* filter, sort and page the ticket queue on the server ([7fd8240](https://github.com/middag-io/middag-php-demo-standalone/commit/7fd8240b156814285acf4081635ed8c67dba72b4))
* generate COVERAGE.md per [@api](https://github.com/api) symbol with a drift test ([a3f64c0](https://github.com/middag-io/middag-php-demo-standalone/commit/a3f64c02e10c57e6ab51c4d9d69a761285b12b54))
* **ui:** render with @middag-io/react 0.44.1 ([3d7938d](https://github.com/middag-io/middag-php-demo-standalone/commit/3d7938df363898776cdae0e97a963eedfbb2b9c3))
* **ui:** render with @middag-io/react 0.45.0 ([8d3be73](https://github.com/middag-io/middag-php-demo-standalone/commit/8d3be7391f60dc3081120452e580f48c542cf3af))


### Bug Fixes

* **deps:** update symfony/http-foundation to 8.1.11 ([5dc2526](https://github.com/middag-io/middag-php-demo-standalone/commit/5dc2526d5d08cea1d92cf1dc1f26fdf9f9f92f75))
* import the ui form contracts from their Contract namespace ([7f7d73b](https://github.com/middag-io/middag-php-demo-standalone/commit/7f7d73b9482ade058750dd5e594c205e14b60011))
* track coverage/api.php ([2ac76b7](https://github.com/middag-io/middag-php-demo-standalone/commit/2ac76b78b042aa95b2471ad72d9ecd21c900fb80))


### Refactoring

* apply the Rector PHP 8.3 set ([dc3c664](https://github.com/middag-io/middag-php-demo-standalone/commit/dc3c664157f4cd37fdf82804cdc2ffd39351fefd))
* realign src/ with the 3-tier concern layout ([af00b8b](https://github.com/middag-io/middag-php-demo-standalone/commit/af00b8b2dd8eb100228a153bed64572f392a6b0c))


### Documentation

* align versioning docs with the version family (ADR-032) ([d755116](https://github.com/middag-io/middag-php-demo-standalone/commit/d755116147a2cf202a66e6186e96ad97344fcee0))
* canonical AGENTS.md, CLAUDE.md symlink (ADR-017) ([519380c](https://github.com/middag-io/middag-php-demo-standalone/commit/519380c3897b7315b60c81924b7f01f8ca26ca28))
* drop pre-v2 deadline text ([8a89c2a](https://github.com/middag-io/middag-php-demo-standalone/commit/8a89c2ab1c94bada8bb5fa9d41d50bc4f0bcc53c))
* match the breaking-change guidance to the version family check ([a347b0c](https://github.com/middag-io/middag-php-demo-standalone/commit/a347b0c2dd9ea8d9f03c01042075f507e7c6e37c))
* point the architecture docs to the hub and state the supported versions ([0e3c9ab](https://github.com/middag-io/middag-php-demo-standalone/commit/0e3c9ab543f3aac5756d40fc006488702b0e577d))
* state that the demo is an example application and add help and status ([3577601](https://github.com/middag-io/middag-php-demo-standalone/commit/357760124946542e77ef8f5f8fb6bc97a9fe4193))

## [0.5.2](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.1...v0.5.2) (2026-07-27)


### Miscellaneous

* **deps:** phpstan 2.2.6 + rector 2.5.8 ([#24](https://github.com/middag-io/middag-php-demo-standalone/issues/24)) ([c606d73](https://github.com/middag-io/middag-php-demo-standalone/commit/c606d732359694797b61345876dd0f08650b5b25))

## [0.5.1](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.5.0...v0.5.1) (2026-06-30)


### Documentation

* fix stale framework version and duplicate changelog entries ([68be0d6](https://github.com/middag-io/middag-php-demo-standalone/commit/68be0d654e5527733ff63141ad73784aefd275f5))


### Miscellaneous

* release 0.5.1 ([da68ca8](https://github.com/middag-io/middag-php-demo-standalone/commit/da68ca84816fb02d54ba5d4e75e51c45bdd1b3b6))

## [0.5.0](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.4.0...v0.5.0) (2026-06-26)


### Features

* **docker:** bake React UI bundle into the image ([0673039](https://github.com/middag-io/middag-php-demo-standalone/commit/06730390068f8ebdb417922adc796448560f0542))

## [0.4.0](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.3.1...v0.4.0) (2026-06-26)


### Features

* **ci:** publish multi-arch docker image (amd64 + arm64) ([a87f832](https://github.com/middag-io/middag-php-demo-standalone/commit/a87f832289bcdc95c21c949642fa5ed2a1b7078d))

## [0.3.1](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.3.0...v0.3.1) (2026-06-26)


### Bug Fixes

* **deps:** release middag-io/framework 0.11.3 bump ([1b5f7c6](https://github.com/middag-io/middag-php-demo-standalone/commit/1b5f7c620c82b1164842832d142ddf1ebab50146))

## [0.3.0](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.2.0...v0.3.0) (2026-06-22)


### Features

* **bootstrap:** adopt host component context in standalone demo ([e2ca4d5](https://github.com/middag-io/middag-php-demo-standalone/commit/e2ca4d5fd195990e555f432f0ba2eb37171938f8))
* **deps:** adopt framework 0.11.0 validation-error i18n contract ([2e98703](https://github.com/middag-io/middag-php-demo-standalone/commit/2e98703eecf6dafab00e2c7aee2f64b2e88e0a52))


### Bug Fixes

* **deps:** bump framework to 0.10.5 (blank input coerced to null) ([52c5dfe](https://github.com/middag-io/middag-php-demo-standalone/commit/52c5dfe0e1e14883b20d0b9c1dc8f19f841e8def))
* **deps:** require framework 0.10.4 so a clean install boots ([1c68ddd](https://github.com/middag-io/middag-php-demo-standalone/commit/1c68ddd7e26e302a16fbf22e6856b7122cb8cfeb))
* **deps:** upgrade to ui 1.0 and framework 0.10.3 ([1feb26b](https://github.com/middag-io/middag-php-demo-standalone/commit/1feb26b3bfcde984a084b4f1f5b9f857183178c8))
* **qa:** track phpstan-baseline.neon so a clean checkout passes ([4260a93](https://github.com/middag-io/middag-php-demo-standalone/commit/4260a934bdbbf346aa339b2b6f34f46117c70017))

## [0.2.0](https://github.com/middag-io/middag-php-demo-standalone/compare/v0.1.0...v0.2.0) (2026-06-03)


### Features

* absorb core and UI library updates ([9e4d04d](https://github.com/middag-io/middag-php-demo-standalone/commit/9e4d04dddb1b8166accb0539d7433d51beb24855))
* absorb framework v0.5.0 OSS fixes + contract-driven frontend ([1d5f034](https://github.com/middag-io/middag-php-demo-standalone/commit/1d5f034aa3c1da9f3e6bc90b80e3b7d39fe75812))
* absorb framework v0.5.1 residual fixes (G2/G3/M10) ([63c2981](https://github.com/middag-io/middag-php-demo-standalone/commit/63c29810da7fce6637033baf80e08155c09bddd3))
* add convenience commands for dev workflow ([0059f02](https://github.com/middag-io/middag-php-demo-standalone/commit/0059f020c85014e84e4eb9a50a0189c4a73842cf))
* add help-desk domain data layer (dual-ORM tickets + agents/customers/SLA) ([2a69d26](https://github.com/middag-io/middag-php-demo-standalone/commit/2a69d266ad94f6b92d5bf42eb346367928770f5e))
* add help-desk engine write-path (ticket commands + entity sources) ([7cb64e2](https://github.com/middag-io/middag-php-demo-standalone/commit/7cb64e23793a51606474c679bbdb93a1decc3be8))
* agents (sidebar + capability gate) and customers (card_grid) pages ([133b3cb](https://github.com/middag-io/middag-php-demo-standalone/commit/133b3cb0b1d77220e5dbcd2af3c68a0ce81a0743))
* align SharedProps + dense_table to @middag-io/react contract ([7d8a6c8](https://github.com/middag-io/middag-php-demo-standalone/commit/7d8a6c843716bc4f667b405e074e7d3a5edc038a))
* async SLA escalation for high/urgent tickets ([b550078](https://github.com/middag-io/middag-php-demo-standalone/commit/b55007899cf7f61d85bf9accc2e890c1a3e5536a))
* close 3 demo gaps — link, html + custom sparkline cells on /agents ([3092ddf](https://github.com/middag-io/middag-php-demo-standalone/commit/3092ddf4b82aacfa63467c2922fca2e7ff155cee))
* close the wizard gap — guided server-driven 2-step ticket create ([08299a7](https://github.com/middag-io/middag-php-demo-standalone/commit/08299a7ba9f96faded2dba85d2efc529bb0ea963))
* contract-driven ui/ React app rendering the live backend ([d5dd3f2](https://github.com/middag-io/middag-php-demo-standalone/commit/d5dd3f23e2ab9c0661252e7a37e236370eaec193))
* dockerize standalone demo (web + worker, optional redis/ui) ([5622476](https://github.com/middag-io/middag-php-demo-standalone/commit/56224768f658aa4e6f16ba93a4bd20eda9f1b996))
* dual-ORM parity proof + help/about pages ([846044f](https://github.com/middag-io/middag-php-demo-standalone/commit/846044fcfa5730879149adc4748def0fbe59a6d8))
* gate JSON API with session #[Auth] ([8a35f43](https://github.com/middag-io/middag-php-demo-standalone/commit/8a35f434ce87794afb344a0308f2b0a2df78b365))
* help-desk dashboard (dashboard layout + custom chart block) ([54c2fda](https://github.com/middag-io/middag-php-demo-standalone/commit/54c2fda3bd2b4d845ef1f3c77a8f94e08c4190fb))
* help-desk ticket list + detail contract pages ([6e09b2d](https://github.com/middag-io/middag-php-demo-standalone/commit/6e09b2d8fb1462821af754817b21da9939a3e787))
* help-desk ticket write path (form pipeline + entity pickers) ([2c952bf](https://github.com/middag-io/middag-php-demo-standalone/commit/2c952bf25c320ad0f45af72a51ec1a8d80c6a8ce))
* rebuild standalone demo for framework 0.4.0 OSS surface ([33bd78a](https://github.com/middag-io/middag-php-demo-standalone/commit/33bd78afa06138ae6417ab68c60644b5032d73c7))
* render login + forms through the canonical framework form pipeline ([3dbfd44](https://github.com/middag-io/middag-php-demo-standalone/commit/3dbfd4415edc3210599dbf93099cd5dbc45615c2))
* retire demo_tasks — promote dashboard to /, ticket-centric throughout ([eece7de](https://github.com/middag-io/middag-php-demo-standalone/commit/eece7ded96f54e71a218f87c2f0a635870dfec6b))
* rich ticket detail — workflow_progress + tabbed detail/activity/SLA ([89a77ff](https://github.com/middag-io/middag-php-demo-standalone/commit/89a77ff02da5a5de9b66b1126309b21705d1edc2))
* self-verifying coverage manifest + /coverage page ([6d63e80](https://github.com/middag-io/middag-php-demo-standalone/commit/6d63e80f52f9fff659aad0433278ce02b80e78a3))
* standalone harness for ui 0.5.0 + framework plumbing + Symfony showcase ([06fa3eb](https://github.com/middag-io/middag-php-demo-standalone/commit/06fa3eb86781c2313db84aa902aadf4de1336121))
* ticket list as cell-renderer showcase (rich_status/annotated/link_group) ([ba4f965](https://github.com/middag-io/middag-php-demo-standalone/commit/ba4f965fef47bec88ce8510cf4fc4f78ac4a7a3d))
* **ui:** custom chart block + tabs alias; drop generic mocks ([0664f43](https://github.com/middag-io/middag-php-demo-standalone/commit/0664f434f2334e515556071068079ee927f4cb5c))
* **ui:** restore standalone dev app — replays real captured contracts, ticket-centric ([d6223d2](https://github.com/middag-io/middag-php-demo-standalone/commit/d6223d2c42e8054e710bb641b98c7f6e534494c6))
* **ui:** wire logoutUrl shared prop for the shell account menu ([3229260](https://github.com/middag-io/middag-php-demo-standalone/commit/32292607c32c3783351c63509c98bed39a4661e3))
* update core and UI dependencies ([d11b48e](https://github.com/middag-io/middag-php-demo-standalone/commit/d11b48e0e897bb45ac62ff8c1a3ce7f648da6a8e))


### Bug Fixes

* adapt demo to relocated ui ContractEnvelopeInterface namespace ([a1bf9d8](https://github.com/middag-io/middag-php-demo-standalone/commit/a1bf9d8708b6bb0d0791bd8fa8b3b003cd59b13e))
* persist estimate_minutes/notify/parent_task + repair task edit ([2eebfe7](https://github.com/middag-io/middag-php-demo-standalone/commit/2eebfe7c0a7b47bb6483cf2d82502c72f23c0106))
* sidebar pages use the 'main' region; link_group tags get hrefs ([fb73e4e](https://github.com/middag-io/middag-php-demo-standalone/commit/fb73e4e289386bf792769362992f1c0a35db2935))
* track src/Coverage/manifest.php (un-ignore from coverage/ pattern) ([d003131](https://github.com/middag-io/middag-php-demo-standalone/commit/d003131c1b4447117fec0eccaf6a84a7cda27c82))
* **ui:** chromeless centered login — custom AuthShell, no app nav for anon ([3d6e8ad](https://github.com/middag-io/middag-php-demo-standalone/commit/3d6e8adf7a4dfb59966c573053b0e26c4cda805b))
* **ui:** Dashboard nav 404'd — link to / (the real route), not /dashboard ([8f6d5f0](https://github.com/middag-io/middag-php-demo-standalone/commit/8f6d5f08665ac6529ecdb2633194ce72485c0512))
* **ui:** de-cramp /agents (full-width), fix markdown code-block contrast, refresh fixtures ([f5500a3](https://github.com/middag-io/middag-php-demo-standalone/commit/f5500a3c339e7d71333eb9fd4690321717402918))
* **ui:** dead list search/pagination — opt tables into clientSide ([bef0798](https://github.com/middag-io/middag-php-demo-standalone/commit/bef07989eabc04325594cb4ff0688feafe2f282a))
* **ui:** edit() seeds entity_picker initialOption (customer/assignee labels) ([c8f30ec](https://github.com/middag-io/middag-php-demo-standalone/commit/c8f30ece36cf591fba003a2376c55c4174bbc697))
* **ui:** Help "Open dashboard" CTA also targeted the dead /dashboard route ([e63a111](https://github.com/middag-io/middag-php-demo-standalone/commit/e63a1115ae32ff44c016296820e192ce712271e8))
* **ui:** metric cards render in the dashboard grid, not stacked full-width ([0c0c55c](https://github.com/middag-io/middag-php-demo-standalone/commit/0c0c55c908a8d8b2e30dc509c39287b9d0e79fda))
* **ui:** New-ticket action, sortable columns, spaced detail tags ([439abd3](https://github.com/middag-io/middag-php-demo-standalone/commit/439abd3cbc97b05f011e6a7ccb017e32d76ff22a))
* **ui:** readable ticket tags — custom tag_chips cell (link_group renders icons) ([251f4cb](https://github.com/middag-io/middag-php-demo-standalone/commit/251f4cbad8637dde4e33b8a6182d8029ec551f2b))
* **ui:** wizard step 2 — fix Select crash, server-validate, real labels ([089a35c](https://github.com/middag-io/middag-php-demo-standalone/commit/089a35c60df88f9c30abe61a053c3382b4f9e2c8))

## 0.1.0 (2026-05-26)


### Features

* middag-php-demo-standalone — reference scaffold (D-053) ([0fbc2bf](https://github.com/middag-io/middag-php-demo-standalone/commit/0fbc2bfc7af56ed7ec0ec7fceb7114b6d4481038))


### Bug Fixes

* **bootstrap:** wire CommandBus + AsyncCommandDispatcher via lazy container ([794d549](https://github.com/middag-io/middag-php-demo-standalone/commit/794d54956057f6e2c00333e6286ed401f3fa4c17))


### Miscellaneous Chores

* force first release as v0.1.0 ([1fbd503](https://github.com/middag-io/middag-php-demo-standalone/commit/1fbd503d8c69856982dfa86a2b9b75e41b57ce13))
