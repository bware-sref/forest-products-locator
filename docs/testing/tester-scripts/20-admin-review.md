## Part 2: Admin review

As of 2026-12-16 12:45 EST.

Every new business and every suggested edit waits for a reviewer before it appears on the site. Reviewers get an email with a link to a review page, where they approve or reject it. Reviewers who are logged in to the admin panel can also reach the same page from the dashboard (script 2.8). The email goes to the site's administrators and to the reviewers for the mill's state; see "Where review emails go during testing" above.

Start with 2.1: the first time you log in to the admin panel, it asks you to set up two-factor sign-in before anything else.

You need the submissions from scripts 1.7 and 1.8, plus one extra of each to reject, and one more suggested edit for 2.8. Make the extras the same way, with different `TEST` names. **Don't delete anything**: we clean up `TEST` records after testing.

### 2.1 Set up two-factor sign-in

1. Open the admin panel at https://fpn.sref.info/admin and log in with your reviewer account's email and password.
2. On the page headed "Set up two-factor authentication", click **Set up** next to **Authenticator app**.
3. Enter your password if asked. Scan the QR code with your authenticator app. If you can't scan it, for example because you're using the phone the code is on, copy the code under "Or enter this code manually" into the app instead.
4. Type the 6-digit code your app now shows into the box, and go to the next step.
5. Save the recovery codes: click **Download** or **Copy** and keep them somewhere safe, apart from your phone. Then click **Enable authenticator app**.
6. Click **Continue**.

What you should see:

- Before you set it up, every admin page brings you back to the setup page.
- The app adds an account named after the site (FPN Admin) and your email address, and shows a new 6-digit code every 30 seconds.
- A wrong or old code is refused with an error, and you can try again.
- There are 8 recovery codes, and the page says they are only shown once.
- **Continue** opens the admin dashboard.

### 2.2 Approve a suggested edit

1. Find the email titled "Mill Edit Submitted (#N)" for your edit from 1.8.
2. Check it shows the mill's name, your email, and when it was sent. Click **Review Edits**.
3. On the review page, compare the current and proposed values.
4. Click **Approve Updates**.
5. Click the **View** link with the mill's name.

What you should see:

- The review page shows a table of current and proposed values, with your changes clearly marked.
- After approving, a page headed "Approved" says you approved the change for that mill, that the person who submitted it will get an email, and that you can close the tab.
- The mill's page shows your changes. If it doesn't yet, wait a few seconds and refresh.
- Within a few minutes, the mill's map pin moves to the new address, and its county changes if the new address is in another county. If the new address can't be found, the mill drops off the map instead, and the admin dashboard lists it under **Not on the map** (script 2.12).

### 2.3 Reject a suggested edit

1. Open the review email for your extra edit and click **Review Edits**.
2. In **Reason for rejection (optional)**, type `TEST rejection reason`.
3. Click **Reject Changes**.
4. Open the mill's page on the public site.
5. Check the inbox of the email address you gave when you suggested the edit.

What you should see:

- A page headed "Rejected" says you rejected the change, shows the reason you typed, and says the person who submitted it will get an email.
- The mill's details are unchanged.
- The rejection email includes your reason.

### 2.4 Approve a new business

1. Find the email titled "New Mill Submitted (#N)" for your business from 1.7, and open its review link.
2. Check every detail you entered is listed.
3. Click **Approve Updates**.
4. Click the **View** link with the business's name.
5. Search the mill list for the business. Then look for it on the map.

What you should see:

- After approving, a page headed "Approved" says you approved the new business.
- The business's page opens from the **View** link, and it appears in the mill list straight away.
- Its map pin may take a few minutes: the address is turned into map coordinates in the background, and its county is filled in at the same time. If there is no pin after 15 minutes, note it.

### 2.5 Reject a new business

1. Open the review link for your extra business.
2. Leave **Reason for rejection (optional)** empty and click **Reject Changes**.
3. Search the mill list for it.

What you should see:

- A page headed "Rejected" says you rejected the new business. It has no reason section and no link to the business.
- The business does not appear anywhere on the site.

### 2.6 Reuse a review link

1. Make sure you are logged out of the admin panel, or use a private browser window. Open the review link from 2.2 again.
2. Log in to the admin panel at /admin with your reviewer account. In the same browser, open the review link from 2.2 again.
3. Open the review link from 2.3 the same way, while still logged in.

What you should see:

- Logged out: a not-found page.
- Logged in: a page headed "Already approved" that says when the change was approved, with links to the mill and to the admin dashboard. There are no Approve or Reject buttons.
- The link from 2.3 shows "Already rejected", with the reason you typed.

### 2.7 Check and hide a mill in the admin panel

1. Log in to the admin panel at /admin with your reviewer account.
2. Open **Mills** from the menu and search for the business you approved in 2.4.
3. Click its row to open it, and check the details on each tab match what you submitted.
4. On the **Contact Information** tab, change its **Telephone** and click **Save changes**. Open its page on the public site.
5. Back in the admin panel, on the **Basic Information** tab, change **Status** to **Pending** and click **Save changes**.
6. Search for it on the public mill list and map.
7. In the admin panel, open **Mills** again and use the filter button to show only **Pending** mills. Open the business, set its Status back to **Approved**, and save.

What you should see:

- If your account is a State Agent, the Mills list shows only your state's mills.
- The admin details match what was submitted and approved.
- The new telephone number shows on the public page straight away.
- While Pending, the business disappears from the public list and map, but still shows in the admin Mills list, including when it's filtered to Pending.
- Once Approved again, it is back on the public site.

### 2.8 Find pending reviews on the dashboard

1. Suggest another edit to a mill, as in 1.8. Don't open its review email.
2. Log in to the admin panel at /admin. The dashboard opens.
3. Find **Pending mill edits** and your edit in it.
4. Click **Review** on your edit's row.
5. Approve or reject it, close that tab, and go back to the dashboard.

What you should see:

- **Pending mill edits** lists the edits waiting for review, oldest first, with the mill, its state, which fields changed, who submitted it and when. A State Agent sees only their own state's.
- **Review** opens the same review page as the email, in a new tab. The dashboard stays open in the first tab.
- Within about 30 seconds of your review, the edit drops off the list without refreshing.

### 2.9 Sign in with a code, and with a recovery code

You need one of the recovery codes you saved in 2.1.

1. Log out of the admin panel: click your initials or picture at the top right, then **Sign out**.
2. Log in again with your email and password.
3. Type the current code from your authenticator app, and sign in.
4. Log out again, and log in with your email and password.
5. Instead of a code from the app, click **Use a recovery code instead**, type one of your recovery codes, and sign in.
6. Log out, and try the same recovery code again.

What you should see:

- After your password, the site asks for the 6-digit code from your authenticator app. Your password alone doesn't get you in.
- The current code signs you in.
- A recovery code signs you in once. Used a second time, it's refused. Cross it off your list.

### 2.10 Manage two-factor sign-in on your profile

1. In the admin panel, click your initials or picture at the top right, then **Profile**.
2. Find **Two-factor authentication (2FA)**. Click **Regenerate recovery codes**, enter the code from your app and your password if asked, and save the new codes.
3. Pretend you have a new phone: click **Turn off**, enter a code from your app and your password if asked, and confirm.
4. Set it up again, as in 2.1. In your app, you can delete the old FPN Admin entry afterwards.
5. On the profile, change your **Name** and click **Save changes**. Change it back the same way.
6. Type a new password into **New password** and **Confirm new password**, but a wrong one into **Current password**, and click **Save changes**. Don't change your real password unless you want to.

What you should see:

- The new recovery codes replace the old ones: an old code no longer works.
- After **Turn off**, the site sends you straight back to set up two-factor sign-in again. You can't use the admin panel without it.
- Your new name shows at the top right after saving.
- With the wrong current password, nothing is saved and **Current password** shows an error.

### 2.11 Reset someone's two-factor sign-in (Superadmins only)

Skip this unless your account is a Superadmin. It's for someone who has lost both their phone and their recovery codes. Use a second test account if you have one, or your own.

1. In the admin panel, open **Users** and open the account.
2. Click **Reset two-factor**, read the message, and click **Reset**.
3. Log in as that account (or, if it's your own, open any admin page).
4. Open **Activity Log** and find the entry for that user.

What you should see:

- **Reset two-factor** appears only on accounts that have two-factor sign-in set up, and only for Superadmins. Administrators don't see it.
- After the reset, the account is sent to set up two-factor sign-in again, as in 2.1.
- The activity log shows the change as two-factor going from **on** to **off**, made by you.

### 2.12 Find mills that need attention

Do this after 2.7, with the business you approved in 2.4.

1. On the admin dashboard, find **Mills needing attention** and note the number on each card.
2. Open **Mills** from the menu, open your business, change **Status** to **Pending** and click **Save changes**.
3. Go back to the dashboard and click the **Stuck in Pending** card.
4. Open your business from that list, set its Status back to **Approved**, and save. Go back to the dashboard.
5. If any other card has a number above 0, click it and open one or two of the mills it lists.
6. Open **Statistics**, then **By State**, and pick your state. Find **Mills needing attention** near the bottom.

What you should see:

- Five cards: **Not on the map**, **Map pin may be wrong**, **Invalid**, **No county** and **Stuck in Pending**, each with a short explanation. A State Agent's numbers cover only their own state.
- After step 2, **Stuck in Pending** is one higher. Clicking it opens the Mills list with the **Needs attention** filter set to Stuck in Pending, and your business is in it.
- After step 4, **Stuck in Pending** is back to where it started.
- A card with 0 isn't clickable. A card above 0 opens a list where every mill has the problem the card describes.
- The statistics section lists the same five problems for your state, with links on the ones above 0. A State Agent's numbers match their dashboard.

### 2.13 Look up a mill's location

You need an account that can edit mills. Use the business you approved in 2.4, or any mill you're allowed to change.

1. In the admin panel, open **Mills**, then open the mill.
2. Click **Look up location** at the top of the page.
3. Wait a minute, then refresh the page and check the address, map coordinates and county.
4. Go back to **Mills**. Tick the boxes beside two or three mills, open the bulk actions menu, and choose **Look up locations**. Confirm.
5. On the dashboard, if **Not on the map** is above 0, click it, select all the mills it lists, and look them up the same way. Check the card again after a few minutes.

What you should see:

- **Look up location** shows on a mill's view and edit pages, but only for accounts that can edit mills.
- A message says the lookup is queued. After a minute or two the address is tidied up, the coordinates and county are filled in, and the mill's map pin matches its address.
- The bulk action says how many mills were queued, and how many were skipped because they have neither an address nor map coordinates.
- Mills whose address the lookup could find drop off **Not on the map**. Any that stay probably have a wrong or incomplete address: note one or two.
- A mill that was **Invalid** and now has coordinates, whether the lookup found them or you typed them in and saved, goes back to **Approved** by itself. A lookup that finds nothing leaves it Invalid.
- If a lookup hits an error (for example the address service is down), it isn't swallowed: the job shows up under **Queue → Failed Jobs** (script 2.14). Superadmins only: note any you see.

### 2.14 Check the job queue (Superadmins only)

Skip this unless your account is a Superadmin. Other roles don't see the **Queue** menu. Background work, such as looking up a mill's location (2.13) and sending emails, runs through this queue.

1. In the admin panel, find **Queue** in the menu, and open **Pending Jobs**.
2. Right after doing 2.13 step 2 or 4 (or any mill edit), come back and look at the list. It refreshes about every 15 seconds. Use the filter to show one queue.
3. Open **Failed Jobs**. If the list is empty, you should see "No failed jobs". Otherwise, click **View** on one row.
4. On a failed job, click **Retry**, read the message, and confirm. Check that it leaves the list, then look at **Pending Jobs**.
5. Delete a failed job you don't need: click **Delete** on its row and confirm. Then tick two or more rows, and try **Retry selected** and bulk delete the same way.
6. If **Pending Jobs** has a job that is stuck, click **Delete**, read the warning, and confirm. Only do this for a job that really is stuck.

What you should see:

- **Queue** has two pages, **Pending Jobs** and **Failed Jobs**, each with a count beside its name. The failed count is red. Both counts are gone when the list is empty.
- Pending Jobs shows each job's ID, name, queue, status (waiting, running, or waiting to retry), attempts and when it was queued. An empty queue says "The queue is empty".
- Most jobs finish within seconds, so the list is often empty or short. That is normal.
- A failed job's row shows when it failed, the job, its queue and a shortened error. **View** shows the full error and stack trace, and the job's UUID, which you can copy.
- **Retry** asks you to confirm, says "Job queued to run again", and takes the job off the Failed list. If it fails again, it comes back.
- Deleting a pending job warns that it will never run.
- Administrators and State Agents don't see the Queue menu, and typing /admin/queue/failed in the address bar gives them an access-denied or not-found page.
