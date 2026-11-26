=== Eigyo Calendar ===
Contributors: tystudiojp
Tags: business days, calendar, holidays, japan, closed days
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.2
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
* Special closing days and special business days for exceptions
* "Today's status" text: "Open today" or "Closed today, our next business day is ..."
* Three ways to add it: blocks, shortcodes and a classic widget
* Lightweight: no jQuery, no JavaScript on the front end, the stylesheet loads only where the calendar is shown
* Accessible: real tables with captions and headers, closed days are marked with text (not only color), today is announced to screen readers
* Easy to restyle with CSS custom properties
* Import closing days from XO Event Calendar or Biz Calendar, with one-click undo
* Translation ready

= Shortcodes =

* `[eigyo_calendar]` shows the calendar. Use `months="1"` to `months="3"` to change the number of months.
* `[eigyo_status]` shows whether you are open today.

= Changing the colors =

Add this to Appearance > Customize > Additional CSS (or your theme's stylesheet) and change the values:

`.bdcal { --bdcal-closed-bg: #fff4e5; --bdcal-closed-color: #8a4b00; --bdcal-today-ring: #1a56db; }`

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

= Does it work with classic themes? =

Yes. Use the shortcode or the "Eigyo Calendar" widget.

= I used XO Event Calendar or Biz Calendar. Can I move my closing days? =

Yes. Open Settings > Eigyo Calendar and use "Import from another plugin" at the bottom. Weekly closing days, special closing days and special business days are copied. This also works after the old plugin has been deleted, as long as its settings are still in the database. Events are not imported. If the result is not what you expected, "Restore the settings from before the import" puts everything back.

= Is there a paid version? =

Yes. Eigyo Calendar Pro is a separate paid add-on with business day types ("Morning only", "Short hours"...), business hours with an "Open now" line, opening hours data for Google, long breaks repeated every year, a closure notice bar and multiple calendars. Everything described on this page is free and stays free. You can try it free for 14 days without a card. Screenshots and prices (in Japanese): https://tystudio-jp.github.io/eigyo-calendar/

== Screenshots ==

1. The calendar on the front end.
2. The settings screen.

== Changelog ==

= 0.1.2 =
* The note about the paid add-on lists its new business hours and opening hours data for Google.

= 0.1.1 =
* The mark in closed day cells is shorter in English ("Off"), so it fits narrow cells.
* The note about the paid add-on now shows a sample and links to its page.

= 0.1.0 =
* First version.
