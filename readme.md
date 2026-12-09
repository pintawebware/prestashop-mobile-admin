# Security fix: versions <= 2.4.4 / the old 2.0 build are vulnerable, upgrade to 2.10.1

Versions up to 2.4.4, including the 2.0 build published here in 2019 (and its GitHub release download), have security vulnerabilities: several API endpoints could be called without a valid login, and request values reached the database unescaped. They are fixed in 2.10.1, which this repository now contains. Every shop running 2.0 should upgrade:

1. Upload `prestashop-mobile-admin-api.zip` from this repository over the installed module (Modules -> Upload a module) and let PrestaShop run the upgrade. Back up first.
2. Change the back-office password of every employee who used the mobile app. This revokes all API tokens issued by the old version.
3. If PHP opcache runs with `opcache.validate_timestamps=0`, restart PHP-FPM / reset opcache after the upload.

Push notifications need the Pinta push service key: add `define('PINTA_MOBILE_API_KEY', 'your-key');` to `config/defines.inc.php` (or set the `APIMODULE_PINTA_API_KEY` configuration value). Without it push and device listing are off; the API works.

The mobile app keeps working: the same login and endpoints are used. Changes are listed in [CHANGELOG](CHANGELOG).

# Installation Instructions:

1. Download the module archive [prestashop-mobile-admin-api.zip](prestashop-mobile-admin-api.zip) from this repository (version 2.10.1). Do not install the old 2.0 release.

2. Enter admin panel of your site, go to “Modules” -> “Modules and Services” -> “Add module”
![2 step](https://raw.githubusercontent.com/pintawebware/prestashop-mobile-admin/master/Images/1.jpg)

3. Press “Choose file” and choose the file you have downloaded, then press “Upload this module”
![3 step](https://raw.githubusercontent.com/pintawebware/prestashop-mobile-admin/master/Images/2.jpg)

4. After uploading press “Install”.
![4 step](https://raw.githubusercontent.com/pintawebware/prestashop-mobile-admin/master/Images/3.jpg)

5. AIn the pop-up window you need to confirm installation by pressing “Go to installation”
![5 step](https://raw.githubusercontent.com/pintawebware/prestashop-mobile-admin/master/Images/4.jpg)

6. Congratulations, the installation of the module is completed.
You can download application for your smartphone using links below:
[iOS](https://itunes.apple.com/us/app/prestashop-mobile-admin/id1225195798?mt=8)
[Android](https://play.google.com/store/apps/details?id=com.pinta.prestashop.prestashopmobileadmin)