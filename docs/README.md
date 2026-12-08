# Install

* Install version 4.2.0 (or newer in the 4.2 series) of the [GLPI PDF plugin](https://github.com/pluginsGLPI/pdf/releases), which supports GLPI 12
* Download [latest release of plugin](https://github.com/LibreSign/libresign-glpi/releases)
* Extract in plugin directory
* Go to `Setup` > `Plugin`

<img src="img/setup_01.png">

* Install and enable plugin

<img src="img/setup_02.png">

* Go to settings of plugin and configure data to access LibreSign API

> PS: Generate app password in Nextcloud by going to `settings` > `security` > `app password`

<img src="img/setup_03.png">

* Go to `General` > `API`

<img src="img/setup_04.jpg">

* Add the IP addresses that are allowed to access the API. This will be the address of the LibreSign server. To do this click in `Add API client`:

* Don't fill Application token

<img src="img/setup_05.jpg">
