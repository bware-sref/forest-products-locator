## Part 1: Public site

As of 2026-12-15 14:36 EST.

Each script has a goal, the steps, and what you should see. If what you see differs, that is a finding, even if the site still works.

### 1.1 Find mills on the list

1. Open the home page, then go to the mill list (https://fpn.sref.info/mill-list) from the menu.
2. Wait for the list to load.
3. Type a word from a mill name you can see into the **Search mill names...** box. On a narrow window or phone, open **Filters** first.
4. Clear the search box.
5. Type nonsense, such as `zzzz`.
6. Click **Clear filters** in the message that appears.

What you should see:

- Grey placeholder cards while loading, then mill cards, with "N mills found." next to the page title.
- After step 3, only matching mills, and the count updates.
- After step 5, "No mills match these filters." with a **Clear filters** button, and "0 mills found."
- After step 6, the full list returns and the search box is empty.

### 1.2 Filter mills

1. On the mill list, open **Filters** if they aren't showing.
2. Pick a state. Then pick a county in that state.
3. Pick a mill type, then a wood type.
4. Click **Clear Filters** at the bottom of the filters.

What you should see:

- The county list only offers counties in the chosen state.
- Each choice narrows the list and updates the count.
- On a computer, each filter you pick is listed under the page title. Clicking one removes just that filter.
- Clear Filters empties every filter and brings back all mills.

### 1.3 Search by location

1. On the mill list, under **Filter by Location and Distance**, click **Use my location** and allow the browser to share your location.
2. Open **Maximum distance** and pick a different distance.
3. Click **Reset Location**.
4. Click **Choose location**, type a city or ZIP code into **Enter an address, city, or zip...**, and look it up.
5. Click **Reset Location**, then **Choose location** again, and try a made-up address, such as `123 Nowhere Road, Atlantis`.

What you should see:

- Right after allowing location, the list narrows to mills within 25 miles, without picking a distance. The panel says "Showing mills within 25 miles of your current location", and on a computer "Within 25 mi of your location" is listed under the page title.
- Changing **Maximum distance** updates the list and the message. The distance list has no option to clear it.
- **Reset Location** brings back all mills and the **Use my location** and **Choose location** buttons.
- A looked-up place filters right away too, and the message names it, such as "Showing mills within 25 miles of Athens, GA".
- A made-up address shows "We couldn't find that location. Try a different address."

### 1.4 Use the map

1. Go to the mill map (https://fpn.sref.info/mill-map).
2. Zoom and drag the map. On a phone, use two fingers.
3. Click a group of mills (a circle with a number) to zoom in, then click a single mill pin.
4. In the pop-up, click **More Information...**
5. Back on the map, use Filters to search for `zzzz`.

What you should see:

- Pins grouped into numbered circles that split apart as you zoom.
- The pop-up shows the mill's name, address, species and mill type.
- **More Information...** opens the mill's page in a new tab.
- After step 5, a notice at the top of the map: "No mills match these filters." with **Clear filters**.

### 1.5 Look at a mill's page

1. From the list, open any mill.
2. Check the details against what the list card showed.
3. Check that phone, email and website links work as links.

What you should see:

- The mill's name, address, contact details, mill types, wood species and a small map with its pin.
- A link: **Update this mill's information**.

### 1.6 Export the list

1. On the mill list, filter to one state.
2. Click **Export**.

What you should see:

- A file named `mills.xlsx` downloads.
- It opens in Excel, Numbers or Google Sheets, and contains only the filtered mills.

### 1.7 Submit a new business

1. Click **Add Your Business** in the menu (https://fpn.sref.info/add-business).
2. Click **Submit** without filling anything in.
3. Fill in the form with a made-up business named `TEST` plus your initials, your own email in **Your Email**, and at least one mill type and wood species.
4. Change **Is the mailing address the same as the physical address?** and check that the mailing address fields show and hide.
5. Click **Submit**.
6. Search the mill list for your business.

What you should see:

- Step 2 shows an error message beside each required field, and the page moves you to the first one.
- Step 5 shows a thank-you or confirmation message.
- Step 6 finds nothing: new businesses appear only after a reviewer approves them (Part 2).

Write down your business name for Part 2.

### 1.8 Suggest an edit to a mill

1. Open any mill's page and click **Update this mill's information**.
2. Check the form is filled in with the mill's current details.
3. Change one or two things, such as the phone number and a wood species. Also change the street address to another real address, a few miles away. Enter your own email in **Your Email**.
4. Click **Submit**.
5. Reload the mill's page.

What you should see:

- A confirmation message after submitting.
- The mill's page is unchanged: edits appear only after a reviewer approves them (Part 2).

Write down the mill's name and what you changed.

### 1.9 Other pages

1. Visit each page from the menu and footer: State Resources, one state's page, FAQ, Contact, About Us. Privacy Policy and Southern Group of State Foresters link to other websites; just check they open.
2. On FAQ, type a word such as `cookies` into **Search the FAQs**, and click one of the questions listed.
3. On Contact, click **Submit** with the form empty, then send a real message with the subject starting `TEST`.
4. Visit a page that doesn't exist, such as https://fpn.sref.info/no-such-page.

What you should see:

- Every page loads with no broken images or obviously missing text.
- The FAQ search lists the questions whose question or answer contains your words. Clicking one scrolls the page to it, and your search stays in the box.
- The empty contact form shows an error beside each required field; the filled-in one shows "Thank you for submitting a contact request."
- The missing page shows a friendly not-found page with a way back to the site.

### 1.10 When location doesn't work

This script changes your browser's location settings on purpose. Put them back as described at the end. If your browser asks again whether to share your location in a later step, that's expected. Do steps 1-9 in Chrome or Safari on a computer; steps 10-11 need Firefox and are optional.

**Blocked location**

1. On the mill list, click **Use my location**. When the browser asks, choose **Block** (Chrome) or **Don't Allow** (Safari).
2. Click **Use my location** again.
3. Allow location for the site again: in Chrome, click the icon at the left end of the address bar and turn **Location** on; in Safari, go to **Safari > Settings > Websites > Location** and set the site to **Allow**. Go back to the mill list without reloading it.
4. Click **Use my location**.
5. Click **Reset Location**.

**A request nobody answers**

6. Reset the site's location setting so the browser asks again: in Chrome, click the icon at the left end of the address bar and choose **Reset permission**; in Safari, set the site to **Ask** in the same settings as step 3. Reload the mill list.
7. Click **Use my location**, but don't answer the browser's question, and don't click anything else. Wait 25 seconds.
8. Now allow location in the browser's question.
9. Click **Reset Location**.

**Location turned off, or not supported (optional, Firefox)**

10. On a Mac, open **System Settings > Privacy & Security > Location Services** and turn location off for your browser. Click **Use my location**. Turn it back on afterwards.
11. In Firefox, type `about:config` in the address bar, accept the warning, search for `geo.enabled` and set it to **false**. Load the mill list. Set it back to **true** afterwards.

What you should see:

- Step 1: the list doesn't change, and a message under the buttons says "Location access is blocked. Allow it in your browser's site settings and try again, or use Choose location to enter an address." **Use my location** still works.
- Step 2: the same message appears again, without the browser asking.
- Step 3: the message goes away by itself once location is allowed. In some browsers it stays until the next step; note which.
- Step 4: the list narrows to mills within 25 miles, as in script 1.3.
- Step 7: the button says "Requesting location…" and can't be clicked. After about 20 seconds the button works again and a message says "Your location request timed out. If your browser is asking for permission, please answer it, or try again."
- Step 8: the location is used anyway, and the list narrows to mills within 25 miles.
- Step 10: a message says "Your location could not be determined. Check your browser or device location settings and try again, or use Choose location to enter an address." **Use my location** still works. Some browsers report this as blocked instead (the step 1 message); note which you saw.
- Step 11: right after loading, a message says "Your browser can't share your location. Use Choose location to enter an address instead." **Use my location** looks greyed out and does nothing; **Choose location** still works.
- In every case, **Choose location** still works.

