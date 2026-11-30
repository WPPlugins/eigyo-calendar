=== Eigyo Calendar ===
Contributors: tystudiojp
Tags: business days, calendar, holidays, japan, closed days
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your business days and closed days on a monthly calendar. Japanese national holidays are built in and calculated automatically.

== Description ==

Eigyo Calendar (営業日カレンダー) is a business day calendar that shows when your shop or office is open, on a clean monthly calendar. "Eigyo" (営業) means "open for business" in Japanese.

Set your regular closing days once, and the calendar keeps itself up to date. Japanese national holidays, substitute holidays and citizens' holidays are calculated automatically from the holiday law, so there is no holiday list to update every year.

= Features =

* Regular closing days by weekday (for example every Sunday)
* Closing days by week of the month (for example the 2nd and 4th Wednesday, or the last Friday)
* Japanese national holidays, calculated automatically (2000-2099)
* Special closing days and special business days for exceptions. Type the dates, or click them on a month calendar on the settings screen
* "Today's status" text: "Open today" or "Closed today, our next business day is ..."
* Previous and next month buttons, so visitors can look up to 24 months ahead (and back)
* Stays right on cached pages: once the script runs, "today" and the status text follow the visitor's clock, in your site's time zone
* Choose the calendar colors on the settings screen, with a preview and a warning when the text is hard to read
* Three ways to add it: blocks, shortcodes and a classic widget
* Lightweight: no jQuery. The stylesheet and one small script (23 KB, about 7 KB compressed) load only where a calendar or today's status is shown, and the calendar works without the script
* Accessible: real tables with captions and headers, closed days are marked with text (not only color), today is announced to screen readers, the buttons and the date picker work with the keyboard
* Easy to restyle with CSS custom properties
* Import closing days from XO Event Calendar or Biz Calendar, with one-click undo
* Translation ready

= Shortcodes =

* `[eigyo_calendar]` shows the calendar. Use `months="1"` to `months="3"` to change the number of months. Add `nav="0"` to hide the previous and next month buttons on that calendar, or `nav="1"` to show them when they are turned off on the settings screen.
* `[eigyo_status]` shows whether you are open today.

= Changing the colors =

Choose the colors under Settings > Eigyo Calendar > Colors. The preview on that screen changes as you pick them.

You can also add this to Appearance > Customize > Additional CSS (or your theme's stylesheet). It takes priority over the colors on the settings screen:

`.bdcal { --bdcal-closed-bg: #fff4e5; --bdcal-closed-color: #8a4b00; --bdcal-today-ring: #1a56db; }`

Other properties: `--bdcal-sun-color`, `--bdcal-sat-color`, `--bdcal-border`, `--bdcal-header-bg`.

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the `eigyo-calendar` folder to `/wp-content/plugins/`.
2. Activate the plugin.
3. Go to Settings > Eigyo Calendar and choose your closing days.
4. Add the "Eigyo Calendar" block, the `[eigyo_calendar]` shortcode, or the widget where you want to show it.

== Frequently Asked Questions ==

= Where do the holidays come from? =

They are calculated in the plugin from the rules of the Japanese holiday law. No external service is contacted and no data is sent anywhere. The calculation was checked against the Cabinet Office's published holiday list for 2000-2027.

= What happens if the holiday law changes? =

The plugin will be updated. Until then you can add or remove any date with "Special closing days" and "Special business days".

= Can I show a holiday as a business day? =

Yes. Either turn off "Closed on Japanese national holidays", or add that date to "Special business days".

= Does it use JavaScript? =

A little, and only on pages that show a calendar or today's status. The script (assets/js/calendar.js, no jQuery) adds the previous and next month buttons, and corrects "today" and the status text when a caching plugin serves a page that was made on an earlier day. The other months, and the status of today on old cached pages, are loaded from your own site (read-only REST routes, `/wp-json/eigyo-calendar/v1/months` and `/wp-json/eigyo-calendar/v1/today`); nothing is sent anywhere else. Without JavaScript the calendar shows the same months as before, without the buttons.

= I use a caching plugin. Is "today" still right? =

Yes, as soon as the calendar's script runs (see the next question if a speed plugin delays JavaScript). The page carries the business days of the 60 days from the day it was made, and the script picks the right day from the visitor's clock, converted to the time zone in Settings > General. Within those 60 days this needs no request to the server. When a cached page is older than that, the script asks your own site for today's status (`/wp-json/eigyo-calendar/v1/today`). If that request fails, the status text is hidden rather than showing a day that is not today. If a cached page is from an earlier month, the current month is loaded when the page opens; if that fails, the calendar stays as it was.

= My cache or speed plugin delays JavaScript. Does that matter? =

Yes, for today's status. Some plugins (for example WP Rocket, LiteSpeed Cache or FlyingPress) have a setting such as "Delay JavaScript execution" that waits until the visitor moves the mouse, scrolls or taps before running scripts. Until then, a cached page shows the status text exactly as it was when the page was made, which may be from an earlier day. The calendar itself is not affected, but "today" is only corrected once the script runs.

To avoid this, add the calendar's script to the exclusions of that setting: the file `eigyo-calendar/assets/js/calendar.js` (script handle `bdcal-front`) and the small data block printed just before it, which starts with `bdcalFrontData`. The script is small and does not hold up the page (it already loads with `defer`).

If a visitor's own clock is set to an earlier day than the day the page was made, the script leaves the page as your site made it, because a page cannot come from the future.

= How do I hide the month buttons? =

For the whole site, turn off "Show previous and next month buttons" under Settings > Eigyo Calendar. For one calendar, choose "Hide" under "Previous and next month buttons" in the block settings or in the widget, or use `[eigyo_calendar nav="0"]`. A block, widget or shortcode that sets its own value keeps it.

= Can another plugin add its own days to the date picker? =

Yes, with the `eigyo_calendar_picker_days` filter. It receives a list and a context (`name`, `id_prefix` and `settings` of the fields) and returns entries like `array( 'start' => '2026-12-29', 'end' => '2027-01-04', 'closed' => true, 'label' => 'Winter break' )`. `end` is optional (at most 400 days after `start`). `closed` should be a real boolean (`true` = closed, `false` = open); the strings `'false'` and `'0'` are also read as open. The last entry that covers a date wins, and the special days typed on the settings screen still come first.

= Does it work with classic themes? =

Yes. Use the shortcode or the "Eigyo Calendar" widget.

= I used XO Event Calendar or Biz Calendar. Can I move my closing days? =

Yes. Open Settings > Eigyo Calendar and use "Import from another plugin" at the bottom. Weekly closing days, special closing days and special business days are copied. This also works after the old plugin has been deleted, as long as its settings are still in the database. Events are not imported. If the result is not what you expected, "Restore the settings from before the import" puts everything back.

= Is there a paid version? =

Yes. Eigyo Calendar Pro is a separate paid add-on with business day types ("Morning only", "Short hours"...), business hours with an "Open now" line, opening hours data for Google, long breaks repeated every year, a closure notice bar and multiple calendars. Everything described on this page is free and stays free. You can try it free for 14 days without a card. Screenshots and prices (in Japanese): https://tystudio-jp.github.io/eigyo-calendar/

== Screenshots ==

1. The calendar on the front end, with today's status and the previous and next month buttons.
2. Click dates on the settings screen to add special closing days and special business days.
3. Choose the calendar colors on the settings screen and see them in the preview.
4. The calendar on a phone, before and after tapping "Next month".

== Changelog ==

= 0.2.0 =
* New: calendars now show previous and next month buttons. Turn them off for the whole site with "Show previous and next month buttons" under Settings > Eigyo Calendar, or for one calendar in the block or widget settings or with `nav="0"`.
* New: on cached pages, "today" and the status text now follow the visitor's clock in your site's time zone. Pages older than 60 days ask your own site for today's status, and hide the status text if that fails.
* New: click dates on a month calendar on the settings screen to add special closing days and special business days. The text boxes still work as before.
* New: choose the calendar colors on the settings screen, with a live preview and a warning when text may be hard to read.
* New for developers: the `eigyo_calendar_picker_days` filter lets another plugin show its own closed days and business days on the date picker of the settings screen.
* The front end now loads one small script where a calendar or today's status is shown. The calendar still works without it.
* Colors set with `.bdcal { --bdcal-... }` in your theme's stylesheet or in Additional CSS now always take priority over the plugin's own colors, including the colors chosen on the settings screen. Before, on classic themes with WordPress 6.8 or older, the plugin's defaults could override such a rule; if you added one then, its colors now show.

= 0.1.2 =
* The note about the paid add-on lists its new business hours and opening hours data for Google.

= 0.1.1 =
* The mark in closed day cells is shorter in English ("Off"), so it fits narrow cells.
* The note about the paid add-on now shows a sample and links to its page.

= 0.1.0 =
* First version.

== Upgrade Notice ==

= 0.2.0 =
Calendars now show previous and next month buttons. To hide them, turn off "Show previous and next month buttons" under Settings > Eigyo Calendar.
