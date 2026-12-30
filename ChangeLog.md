# CHANGELOG MODULE TROMBINOSCOPE FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 1.1

- Remove the usage statistics request sent on module activation: the module does not contact any external server.
- Use the standard Dolibarr link and tooltip of the users and members. The whole name is now displayed in the main color.
- Minimum version is now Dolibarr 16 (tested from 16 to 24).
- Code comments in English, translated label for the "disQutons modules" family.

## 1.0

Initial version, extracted from the trombinoscope of the Intranet module.
- Users or members as source, with filters by user group or member type.
- Member or user photo, whichever exists, served by Dolibarr viewimage.php (thumbnails + browser cache).
- Configurable fields, including complementary attributes of members and users.
- Newcomers highlighting, instant search, "Newcomers" widget.
- Automatic integration into the Intranet module menu.
- On first activation, imports the trombinoscope settings of the Intranet module.
- French, English, German, Italian and Spanish translations.
