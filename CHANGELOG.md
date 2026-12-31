# Changelog

The release notes of every version. The pipeline copies the text of a version into its release, so the heading must start with the name of the tag.

## v4.3.1 (30 December 2026)

**The right design after every update**

### Fixed
- **Browsers load the new design after an update.** Before, they could use the CSS and JavaScript of the old version, until somebody cleared the cache

### For developers
- **[AGENTS.md](https://github.com/farisc0de/Uploady/blob/main/AGENTS.md)** explains how the code works and how to add something. It is for developers and for AI coding tools
- **PHPStan and PSR-12** are checked for every pull request. Run `composer check` in `tests/` to do the same on your computer
- Some small mistakes that PHPStan found are corrected. They did not cause visible problems

### Before you update
- This version does not change the database, but a backup is always a good idea
- The rules for Apache and Nginx did not change
- Follow the [update steps](https://github.com/farisc0de/Uploady/blob/main/README.md#updating)

## v4.3.0 (27 December 2026)

**See your design before visitors do, and block bots without Google**

**Uploading a logo or a favicon works again.** In v4.2.2, the page said that the image was saved, but nothing changed.

### New

**Custom code**
- **Preview** your CSS and JavaScript on the real website before visitors see it. Changes that are not published are saved as a draft for all admins
- **Versions:** look at the last 10 versions of each code and restore one with a click
- **Code for the page head,** for example for verification tags, fonts or a cookie banner. Like JavaScript, it is not used on pages with a password
- The editor warns before changes that are not saved get lost

**Dashboard**
- **Interactive charts:** select 7, 30 or 90 days or 12 months, and the number or the size of the files
- Point at a bar or tap it to see the details. Bars and countries open the list of their files
- The charts can be read on phones

**Protection against bots**
- **Cloudflare Turnstile** is an alternative to Google reCAPTCHA for the login, signup, activation and report forms. Your website does not have to use Cloudflare

### Security
- The login form is checked for bots before the password. Before, bots could find out if a password was correct, even if reCAPTCHA was on

### Fixed
- **The logo and the favicon can be uploaded,** and there is a message if an image is not accepted
- **The API uses the size limit of the role.** Before, it was always 50 MB, and limits like 1.5 MB caused an error
- File names can have an apostrophe, for example `Bob's notes.txt`
- If the server has a problem with its disk, the upload can be tried again

### Changed
- PhpFileUploading is updated to version 4. The package google/recaptcha is not needed any more

### Before you update
- **Back up your files and your database.** Uploady updates the database when it is opened for the first time
- **reCAPTCHA:** if you use it, it stays on. Test the login in a private window after the update. If nobody can log in, the README explains [how to turn it off](https://github.com/farisc0de/Uploady/blob/main/README.md#protection-against-bots)
- **API programs:** files that are larger than the limit of the role are rejected now. Check the limits under **Roles**
- **Custom code:** yours stays as it is. "Save" is now called "Publish"
- **Privacy policy:** if you turn on Turnstile, mention that Cloudflare gets the IP addresses of visitors
- The rules for Apache and Nginx did not change
- Follow the [update steps](https://github.com/farisc0de/Uploady/blob/main/README.md#updating)

## v4.2.2 (27 December 2026)

**Private links stay private with Google Analytics and AdSense**

Please update soon if you use Google Analytics or AdSense. Both are off by default, and other websites are not affected.

### Security
- **Google no longer gets the links and names of files.** Google Analytics and AdSense were on every public page, also on download pages and on the page to reset a password. Google could get the address and the title of these pages
- Pages do not tell the next page or other websites their full address any more
- The share buttons do not put the link of a file into the page, because Google Analytics records clicks on links to other websites

### Changed
- **AdSense and Google Analytics are only used on the home page, the supported formats and your own pages,** for example your terms. There are no ads and no visitor statistics on download pages any more. The admin panel still counts the downloads

### Before you update
- **If you used Google Analytics:** it may already have stored links to files. You can delete this data in Google Analytics. To make sure that nobody can use an old link, delete the file and upload it again, or add a password
- This version does not change the database, but a backup is always a good idea
- Follow the [update steps](https://github.com/farisc0de/Uploady/blob/main/README.md#updating)

## v4.2.1 (27 December 2026)

**Security, original file names in the API, and more privacy**

Please update soon, because this version fixes a security problem.

### Security
- **Visitors can no longer fake their IP address.** Before, they could avoid the limits for each visitor, for example for abuse reports and wrong file passwords, and a wrong address could be stored with an upload. The limits for each account and file were not affected
- The Docker image had the same problem in its web server

### Fixed
- **The API keeps the original file name.** Before, a file that was sent as `invoice.pdf` got a random name. Only the name on the disk is random now. Files that were uploaded before keep their random name
- In the API, `filehash` is the SHA-256 hash and `filemime` the type of every file. Before, this was different for files from the upload page
- The buttons of My Files were too far apart

### New
- **Setting to turn off the country lookup.** To find the country of an upload, Uploady sends the IP address of the uploader to country.is or ipapi.co. This is still on by default, because the dashboard shows the countries. You can turn it off under **Settings → External services**

### Documentation
- The README is rewritten, with new guides and a list of the data that Uploady stores
- The security policy explains how to report vulnerabilities privately

### Before you update
- Back up your files and your database. Uploady updates the database when it is opened for the first time
- **If there is a proxy, load balancer or CDN in front of your website:** Cloudflare, and proxies with a private address or in a Docker network, work without any change. For others, set `UPLOADY_TRUSTED_PROXIES` to their address. Otherwise all visitors seem to have the same address and share the limits. See [Proxies](https://github.com/farisc0de/Uploady/blob/main/README.md#proxies)
- **Docker:** build the image again with `docker compose up -d --build`
- **Privacy policy:** if the country lookup is on, mention that IP addresses are sent to country.is or ipapi.co
- **API programs:** `filename` is the original name now. Use `directlink` if you need the name on the disk
- Follow the [update steps](https://github.com/farisc0de/Uploady/blob/main/README.md#updating)

## v4.2.0 (27 December 2026)

**Receive files from anyone, and uploads that continue**

This version adds upload requests, uploads that survive a lost connection, and backup codes for 2FA.

### New

**Upload requests**
- Create a link under **My Files → Upload requests**, and people without an account can send files into yours
- Add a message, a password, a last day or a maximum number of files if you want
- My Files shows which request a file belongs to, and the name of the sender if they entered one
- Senders never see your other files, your email address or your free space
- Close, reopen or delete a request at any time. The files you received stay

**Better uploads**
- Uploads continue after a lost connection instead of starting over. This also works after closing the page, if you choose the same file again within a day
- Files can be larger than the upload limits of PHP, because the upload page sends them in small parts. The limits of the roles still apply

**Backup codes for 2FA**
- Users get 10 codes when they turn on 2FA, so they can still log in if they lose their phone. Each code works once

**Automatic deletion**
- Expired files are deleted about once an hour while people visit the website. No setup is needed
- For exact times, use `bin/delete-expired-files.php` in a [scheduled task](https://github.com/farisc0de/Uploady/blob/v4.2.0/README.md#deleting-expired-files)
- Set **Days until deletion** for each role, for example 7 days for guests. Users can choose a shorter time, but not a longer one. Files that were uploaded before keep their time

### Security
- Login, permissions and the form token of all form actions are now checked in one central place, so new actions are protected by default
- Uploads and turning languages on or off are better protected against requests from other websites

### Fixed
- Users could be logged out during a long upload while they used the website in another tab

### Before you update
- **Back up your files and your database.** Uploady updates the database when it is opened for the first time
- **Upload requests are on by default,** even if public uploads are off. You can turn them off in **Settings → Access and security**
- **Users who already use 2FA have no backup codes yet.** They can create them on their account page under **Two-Factor Authentication → Manage**
- **Files that have already expired are deleted from the disk** about an hour after the update. Nobody could open them any more
- **Your own scripts:** programs that send files to `actions/upload_file.php` stop working. Use the API instead, which did not change. The API still needs the whole file in one request
- **Privacy policy:** the name a sender enters and their IP address are stored with the file
- The Nginx rules did not change since v4.0.0

Then follow the [update steps](https://github.com/farisc0de/Uploady/blob/v4.2.0/README.md#updating).

## v4.1.2 (27 December 2026)

**Better protection for accounts**

This version makes it much harder to take over an account with a stolen session. Please update soon.

### Security
- **A new password ends all other sessions.** Before, somebody with a stolen session stayed logged in. The same happens after a password reset and if 2FA is turned on or off
- **Important changes need the current password:** a new password or email address, 2FA, the API key, and deleting the account. Wrong passwords are limited and appear in the activity log
- The API key is only shown after the password was entered

### New
- **Log out all other devices** with a button on the account page. Trusted devices need a 2FA code again

### Fixed
- The account page said that people can log in with their email address, but only the username works

### Before you update
- Back up your files and your database. Uploady updates the database when it is opened for the first time
- Nobody is logged out by the update
- Admins also need their current password to change their own email address or password in the admin panel
- Follow the [update steps](https://github.com/farisc0de/Uploady/blob/main/README.md#updating)

## v4.1.1 (26 December 2026)

**Stability, speed and security**

### Fixed
- **Text encoding:** on database servers with an old default encoding, for example MySQL 5.7, texts like Arabic were stored in a form that only Uploady could read. All texts are now stored as UTF-8, and existing ones are repaired by the update
- On these servers, an admin with a name like "müller" could not log in after the installation

### Faster
- **Search, filters, My Files and the dashboard** are much faster on large websites. With 100,000 files, a search took up to 24 seconds and now takes about 0.3 seconds

### Security
- **Replace your API key** on the account page. The old key stops working at once
- **Custom JavaScript no longer runs on pages with a password or a security code,** for example the login, the account page and the settings of a file

### New
- **Safe mode:** if your custom code breaks the website, open `/login.php?safe=1`. It turns the code off, but only for you

### Before you update
- **Back up your files and your database.** The first page after the update takes longer on large websites, about 10 to 20 seconds with 100,000 files
- **Custom JavaScript:** if you use it on the login or the account page, it does not run there any more. Custom CSS still works on all public pages
- If a website was moved from an old database server to a newer one before this update, its texts are not repaired automatically
- Follow the [update steps](https://github.com/farisc0de/Uploady/blob/main/README.md#updating)

## v4.1.0 (26 December 2026)

**Short links, sharing, tags and comments**

### New
- **Short links:** every file has a link like `https://yourdomain.com/?f=Kx7mQ2pR9b`. All copy buttons and the QR code use it, and it needs no rules for your web server. Old links keep working
- **PDF preview:** PDF files open on the download page. Phones show a button that opens the file
- **Share buttons:** they open the share menu of the device, or a window with WhatsApp, Telegram, X, Facebook, LinkedIn and email
- **Tags:** organize your files with private tags, also several files at once, and filter My Files by them
- **Comments:** users with an account can comment on a file. Everyone who can open the file can read the comments
- The API returns the short link as `shortlink`

### Changed
- **ShareThis is removed,** because it collected data about visitors. The new share buttons replace it, and its settings are deleted

### Fixed
- **Pressing Enter on a selected file or user deleted it without a question**
- Files that were uploaded with the API had no preview
- The activity log could record that a file was deleted although it belonged to someone else

### Before you update
- **Back up your files and your database.** Uploady updates the database when it is opened for the first time
- Follow the [update steps](https://github.com/farisc0de/Uploady/blob/main/README.md#updating)
- **Comments and share buttons are turned on after the update,** also for existing files. You can turn them off in the settings under "Access and security"
- Comments show the username of the author. Mention this in your privacy policy

## v4.0.0 (25 December 2026)

**A new design and tools for teams**

### New
- **New design** for the website, the admin panel and the installer. It works on phones, in dark mode and in Arabic, and loads nothing from other servers
- **Upload page:** progress for every file, cancel, try again, and copy the links
- **File passwords:** visitors have to enter a password before they see anything about a file
- **Blocked files:** admins can block a file and all copies of it
- **Report inbox:** abuse reports appear in the admin panel
- **Activity log:** logins and changes by users and admins
- **Storage limits** for each role
- **Brand color** for the whole website
- Own pages can be shown in the footer, and are created in one step

### Fixed
- QR codes were loaded from another website, which could see the links of all files
- Files whose name was not UTF-8 were stored without a name and links
- Guests saw a wrong size limit
- After an image was edited, its page showed the old size and checksum

### Before you update
- **Back up your files and your database.** Uploady updates the database when it is opened for the first time
- Follow the [update steps](https://github.com/farisc0de/Uploady/blob/v4.0.0/README.md#updating). Delete the old files, so no outdated files stay on the server
- **Nginx:** replace your rules with the [new ones](https://github.com/farisc0de/Uploady/blob/v4.0.0/README.md#nginx)
- **Own CSS and JavaScript:** the structure of the pages has changed, and jQuery and Font Awesome are gone, so check your own code
- The database user needs the permissions CREATE, ALTER and INDEX
- The activity log and reports store IP and email addresses. Mention this in your privacy policy

### Tested
- 494 tests on Windows with MariaDB and on Linux with MySQL 9.4
- Updates from a real v3.1.9 website, with and without Docker

## Older versions

They are on the [releases page](https://github.com/farisc0de/Uploady/releases).
