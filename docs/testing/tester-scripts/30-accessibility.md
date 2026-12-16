## Part 3: Accessibility setup

As of 2026-12-15 14:36 EST.

Part 3 checks the site works for people who can't use a mouse, can't see the screen, or need it enlarged. You don't need any experience; spend 15 minutes on this setup first, then the scripts in the next section.

### Keyboard-only browsing

On a Mac, Safari skips links when you press Tab unless you turn it on. Do both of these once:

1. **System Settings > Keyboard**: turn on **Keyboard navigation**.
2. **Safari > Settings > Advanced**: turn on **Press Tab to highlight each item on a webpage**.

Chrome and Firefox tab to links without changes. The keys you need:

| Key             | Does                                             |
| --------------- | ------------------------------------------------ |
| Tab / Shift-Tab | Next / previous link, button or field            |
| Return          | Follow a link, press a button, submit a form     |
| Space           | Press a button, tick a checkbox, scroll the page |
| Arrow keys      | Move within a menu, list of options, or the map  |
| Escape          | Close a menu, pop-up or dialog                   |

### VoiceOver on a Mac

Use **Safari** with VoiceOver; it is the pairing Apple supports best.

1. Turn VoiceOver on and off with **Command-F5**. On a Mac with Touch ID, you can also hold Command and press the Touch ID button three times.
2. The first time, macOS offers a short tutorial. Take it; it takes about 10 minutes.
3. Open **VoiceOver Utility** (System Settings > Accessibility > VoiceOver > Open VoiceOver Utility). Under **Speech**, slow the speaking rate if it is too fast.
4. Leave the **caption panel** on. It shows what VoiceOver says, so you can copy it into your notes.

VoiceOver commands all start with **Control-Option**, written **VO** below. Hold both, then press the other key.

| Keys                                    | Does                                                                                                                                               |
| --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| VO-Right Arrow / VO-Left Arrow          | Next / previous item                                                                                                                               |
| VO-Space                                | Click the current item                                                                                                                             |
| VO-A                                    | Read from here; press **Control** to stop                                                                                                          |
| VO-Command-H                            | Next heading                                                                                                                                       |
| VO-Command-J                            | Next form field                                                                                                                                    |
| VO-U                                    | The rotor: lists of headings, links, form fields and page regions. Left/Right Arrow switches list, Up/Down picks, Return goes there, Escape closes |
| VO-Shift-Down Arrow / VO-Shift-Up Arrow | Step into / out of a group, such as a table                                                                                                        |

Tab and Shift-Tab still work while VoiceOver is on, and VoiceOver reads each item you land on.

### VoiceOver on an iPhone (optional)

Set up the shortcut **before** turning VoiceOver on, because VoiceOver changes how touch works.

1. **Settings > Accessibility > Accessibility Shortcut**: choose **VoiceOver**. Now three quick presses of the side button turn it on and off.
2. Use Safari.

| Gesture                            | Does                                                                                            |
| ---------------------------------- | ----------------------------------------------------------------------------------------------- |
| Tap                                | Select an item and hear it                                                                      |
| Double-tap                         | Activate the selected item                                                                      |
| Swipe right / left with one finger | Next / previous item                                                                            |
| Two-finger tap                     | Pause or resume speech                                                                          |
| Three-finger swipe up / down       | Scroll                                                                                          |
| Twist two fingers like a dial      | The rotor: choose headings, links or form controls; then swipe down / up to move by that choice |

### Zoom and display settings

- **Command-plus / Command-minus** zooms the page in the browser; **Command-0** resets it.
- **System Settings > Accessibility > Display**: **Reduce motion** and **Increase contrast** are used in script 3.6.

## Part 3: Accessibility scripts

In these scripts, "you should hear" means roughly these words; exact wording varies. Write down what VoiceOver actually said (copy it from the caption panel) whenever it differs, says nothing, or says something confusing.

### 3.1 Keyboard only (no VoiceOver)

Put the mouse or trackpad out of reach. Do this on the home page, mill list, mill map, one mill's page, add-a-business, and contact.

1. Load the page and press **Tab** once.
2. Keep pressing Tab through the whole page, then Shift-Tab back a few steps.
3. Use every menu, button, filter and dropdown with the keyboard alone.
4. On a narrow window (or zoomed to 200%), open the menu button at the top, move through it, and press Escape.
5. On the mill map, Tab to the map and use the arrow keys and **+ / -**. Tab to a mill pin and press Return.
6. On the mill list in a full-size window, the Filters panel is open beside the list. Tab to its close button (×) and press Return. Then press Return on **Filters** to open it again.
7. Make the window narrow (or zoom to 200%), open **Filters**, and press Escape.
8. On the mill list, in the Filters panel, Tab to **Use my location** and press Space, allowing location if the browser asks.
9. Press Space to open **Maximum distance**, use the arrow keys to pick a distance, and press Return.
10. Tab to **Reset Location** and press Return.
11. Tab to **Choose location** and press Return, then Tab to **Cancel** and press Return.

What you should see:

- The first Tab shows a **Skip to main content** link; Return on it jumps past the menu.
- You can always see where you are: a clear outline or highlight on the current item.
- The order follows the page: top to bottom, left to right. Focus never disappears or gets stuck.
- Everything you can click, you can also reach and use with the keyboard.
- The map pans and zooms with keys; a pin's pop-up opens with Return and closes with Escape.
- In a full-size window, the × hides the Filters panel and focus goes to the **Filters** button, which opens it again. Escape doesn't close this panel, since it isn't a pop-up.
- In a narrow window, Escape closes Filters and the menu, and focus goes back to the button that opened them.
- In steps 8-11, focus stays in the Filters panel as the location controls change: after the location is used, it lands on **Maximum distance**; after Reset Location, on **Use my location**; after Choose location, in the address box; after Cancel, on **Choose location**. It never jumps to the top of the page, including while the browser asks for permission.
- In step 9, Return picks the highlighted distance. Space types a space into the list's search box instead, which is expected.

### 3.2 VoiceOver: page structure

Use Safari with VoiceOver on. Do this on the home page, mill list, one mill's page and one state's page.

1. Open the rotor (**VO-U**) and look at the **Headings** list, then the **Landmarks** list.
2. Close the rotor. Press **VO-Command-H** repeatedly to move heading by heading.
3. Press **VO-Right Arrow** through the top of the page and the footer.
4. On a mill's page, find each image and link.

What you should hear:

- Exactly one top-level heading ("heading level 1") naming the page, with sensible headings below it.
- Landmarks including a banner (the header), navigation "Main", main, content information (the footer), and navigations "Footer" and "Site Information".
- Every link says where it goes. No links read as just "link", "click here" or a web address.
- Images are described, or skipped if they are decoration. Nothing reads as a file name such as "IMG_2034.jpg".

### 3.3 VoiceOver: forms

Do this on add-a-business and contact.

1. Move into the form with **VO-Command-J**, field by field.
2. On mill type and wood species, pick two options each, then remove one with its × button.
3. Submit the form empty.
4. Move to the first field with an error.
5. Fill in the form correctly and submit.

What you should hear:

- Each field's name, its type ("edit text", "pop-up button") and whether it is required.
- On the × buttons: "Remove" plus the option's name, such as "Remove Sawmill, button".
- After an empty submit: the errors are announced, and each field with a problem says "invalid data" and its error message.
- After a correct submit: the confirmation message is read out without you hunting for it.

### 3.4 VoiceOver: searching for mills

1. On the mill list, open **Filters** and type a mill name into the search box.
2. Wait without moving.
3. Type `zzzz` and wait.
4. Move to **Clear filters** in the message and press **VO-Space**.
5. Repeat steps 1-3 on the mill map, then find a mill pin with VO-Right Arrow.
6. Back on the mill list, move to **Use my location** and press **VO-Space**, allowing location if asked.
7. Click **Reset Location**. Then block location for the site (see script 1.10, step 1) and press VO-Space on **Use my location** twice.

What you should hear:

- "Loading mills…", then "N mills found.", read out on their own while you stay in the search box.
- After `zzzz`: "0 mills found."
- After Clear filters: you land on the page title, such as "Mill List, heading level 1", then hear the new count.
- On the map, each pin reads as the mill's name, and VO-Space opens its pop-up.
- After step 6, you land on the distance list and hear something like "Maximum distance, 25 miles, pop-up button, Showing mills within 25 miles of your current location", then the new count.
- After step 7, "Location access is blocked…" is read out each time, and you stay on **Use my location**. If the second time is silent, note it.

Afterwards, allow location for the site again (see script 1.10, step 3).

### 3.5 VoiceOver: searching the FAQs

1. On the FAQ page, move to **Search the FAQs** with **VO-Command-J** and type `cookies`.
2. Wait without moving.
3. Press **Down Arrow** to move through the results, then **Return** on one.
4. Press **VO-A** to read from there, then press **Control** to stop.
5. Go back to the search box. Clear it, type `location`, and wait. While the results are showing, press **VO-Right Arrow** a few times.
6. Press **Escape**.
7. Type `location` again if it's gone, then press **Tab** while the results are showing.
8. Clear the search box and type `zebra`.

What you should hear:

- On the search box: "Search the FAQs", and that it's a text field (VoiceOver may say "combo box").
- After typing: "N questions found." on its own, while you stay in the search box.
- On each result: the question, then its category, such as "Does the site use cookies? Finding Mills".
- After Return: VoiceOver moves to that question and its answer, and VO-A reads the answer. The search box still has your words in it.
- With the results showing, VO-Right Arrow stays among the results and the search box rather than moving into the page behind. That's expected; write down if it does anything else.
- Escape closes the results and leaves you in the search box.
- **Tab with the results showing:** the results close, and you hear the next item on the page clearly. Write down exactly what VoiceOver said. Silence, "dimmed", or a blank there is a problem.
- After `zebra`: "0 questions found." and "No questions match "zebra"."

### 3.6 Zoom, reflow and display settings

1. Make the browser window about 1280 pixels wide (roughly a laptop screen's full width), then zoom to **200%** (Command-plus several times). Use the mill list, a mill's page, and add-a-business.
2. Zoom to **400%** and repeat.
3. Turn on **Reduce motion**, then reload the home page, map and mill list.
4. Turn on **Increase contrast**, and look over the same pages.

What you should see:

- At 200%, nothing overlaps or is cut off, and all text is readable.
- At 400%, the page becomes a single column. You only scroll up and down, never sideways, except on the map and wide tables.
- With Reduce motion, no large sliding or zooming animations.
- Text and buttons stay readable against their backgrounds, in both settings.

### 3.7 iPhone with VoiceOver (optional)

1. Turn VoiceOver on with the side-button shortcut and open the site in Safari.
2. Swipe right through the home page.
3. Open the menu, go to the mill list, and search with the rotor set to **Form Controls**.
4. Repeat script 3.3 on the contact form.
5. On the FAQ page, search for `cookies` and double-tap a result.

What you should hear:

- The same as 3.2 to 3.5: named buttons and links, a heading for each page, counts announced after a search, and errors read out after submitting.
- Picking an FAQ result moves VoiceOver to that question.

