# Tester Scripts: UAT and VoiceOver

## Before you start

As of 2026-12-15 14:36 EST.

These scripts walk you through the Forest Products Network site task by task: what to do, and what should happen. Do them in order within a part; the parts can be done separately, by different people.

| Part             | What it covers                                                                  | Who                                         | Time                                       |
| ---------------- | ------------------------------------------------------------------------------- | ------------------------------------------- | ------------------------------------------ |
| 1. Public site   | What visitors do: find mills, submit a business, suggest an edit, contact us    | Anyone                                      | About 75 minutes                           |
| 2. Admin review  | Signing in to the admin panel, and approving and rejecting what visitors submit | Testers with a reviewer account and a phone | About 75 minutes                           |
| 3. Accessibility | Using the site by keyboard only, with VoiceOver, and zoomed in                  | Anyone with a Mac; iPhone optional          | About 90 minutes, can be split across days |

**Use the test site, never the live one.** Your submissions create real records and send real emails.

- Test site address: https://fpn.sref.info
- Reviewer accounts for Part 2: You must use an account with one of the following roles to review Mill submissions: State Agent, Administrator, Superadmin.
- Authenticator app for Part 2: the admin panel asks for a code from an authenticator app on your phone each time you log in. Install one before you start, such as Google Authenticator, Microsoft Authenticator or Authy. A password manager that shows sign-in codes, such as 1Password, also works.
- Where review emails go during testing: Emails will be sent to the email address associated with your user account.

**Use made-up data.** Invent business names that start with `TEST`, such as `TEST Oak Ridge Sawmill`, so they are easy to find and clean up. Use your own email address in "Your Email" so you receive any replies.

**Go slowly on forms.** The site limits how often one internet connection can submit: one business submission or contact message per minute, and ten per day. Testers in the same office share a connection. If a submission fails with an error, or the mill list says "We couldn't load the mills", wait a minute and try again, and note it in your results.

**Browsers.** Do Part 1 in the browser you normally use. If you can, repeat a few tasks on a phone. Note your browser and device in your results.

## How to report a problem

Write down every problem, even small or unsure ones; we would rather sort through extras than miss something. Mark each script in the results table at the end, and add one note per problem with these details:

| Detail                  | Example                                                             |
| ----------------------- | ------------------------------------------------------------------- |
| Script and step         | 1.4, step 3                                                         |
| Page address            | https://fpn.sref.info/mill-list                                     |
| What you did            | Typed `pine` in the search box                                      |
| What happened           | The list went blank and stayed blank                                |
| What you expected       | Mills with pine in their name or species                            |
| Browser and device      | Safari 19, MacBook; or Chrome, Pixel 8                              |
| Screenshot or recording | Attach one if you can. On a Mac, Shift-Command-5 records the screen |

Give each problem a severity:

- **Blocker**: you could not finish the task at all.
- **Major**: you finished, but only with a workaround, or the result was wrong.
- **Minor**: confusing wording, odd layout, or a small visual glitch.

Send your notes to: bware@sref.info

