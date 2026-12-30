# Email Validation for Flarum

An extension that checks the email address of people who sign up to your forum by themselves, with
[email-validation.org](https://email-validation.org/). It starts by only marking accounts; stopping a bad sign-up is a setting.

The extension is free (MIT). Checks are a paid service: each uses at most one credit of your account.

**This is a beta.** It ran in a real Flarum 2.1.0 with PHP 8.4.28 and SQLite, against a stand-in for our API,
not yet with MySQL or in Flarum 1.8. Try it on a copy of your forum first.

## What you need

- Flarum 1.8 or 2 on PHP 8.1 or later (Flarum 2 itself needs 8.3), with cURL and mbstring, and Composer on the command line.
- An [API key](https://email-validation.org/app/api-keys/) with **Validate addresses** and a daily credit cap. For the
  connection test also tick **Read balance and usage**.

## Install

In your Flarum folder:

```bash
composer config repositories.email-validation vcs https://github.com/email-validation-dev/email-validation-flarum
composer require email-validation/flarum-signups
php flarum cache:clear
```

Then enable "email-validation.org: check sign-ups" in the admin area. On its page, choose the region, paste the key,
click **Save these settings**, then **Test the connection (free)**.

Every setting, a free try and how to take it out again: https://email-validation.org/docs/guides/flarum/

## Good to know

- **Sent to us:** the address of a person who makes an account. No user name and no IP address.
- **No answer, no harm:** when a check cannot be made, the person gets in.
- **Not checked:** accounts an administrator makes, and addresses another login has confirmed already.

Questions: support@email-validation.org
