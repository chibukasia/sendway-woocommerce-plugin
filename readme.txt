=== SendWay for WooCommerce ===
Contributors: fecntechnologies
Tags: woocommerce, shipping, delivery, kenya, courier
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Deliver anywhere in Kenya from your Nairobi shop. Live rates at checkout, a pickup-town picker or door delivery in Nairobi for your customers, and parcels booked for you.

== Description ==

SendWay collects parcels from your shop in Nairobi and delivers them to pickup
points in towns across Kenya. This plugin puts that inside WooCommerce.

Your customer picks the town they will collect from, sees the real delivery
price for it, and pays once. When the order is ready, the parcel is booked
automatically — no copying addresses into another system.

= What it does =

* **Real rates at checkout.** Priced on the destination town and the weight of the cart, not a flat guess.
* **A town picker your customers understand.** They choose where they will collect, grouped by county.
* **Parcels booked automatically.** When an order reaches the status you choose, the parcel is created.
* **Tracking everywhere they look.** On the order page, in their account, and in the completed-order email.
* **Delivery updates without polling.** SendWay tells your shop when a parcel is collected, has arrived, or is picked up — and completes the order for you.
* **Pay-on-delivery reconciled.** When SendWay collects cash for you, the order note records what was collected, the fee, and what was credited to your wallet.

= Try it before it is real =

A test API key runs the whole flow — rates, checkout, booking — without a
parcel ever being collected or anything charged. Test orders are clearly
marked in admin so nobody confuses one for a real delivery.

== External services ==

This plugin connects to the SendWay API at `https://api.shopinn.co.ke` to price
and book parcels. It is required for the plugin to do anything.

Sent to SendWay when a quote is requested: the destination town, the weight of
the cart, and your shop's collection coordinates.

Sent when a parcel is booked: the recipient's name, phone number, email address
if you collect one, the destination town, the item description, the weight, and
the order total as a declared value.

SendWay receives no data from visitors who do not check out, and nothing is
sent to any other service.

Terms: https://sendway.co.ke/terms
Privacy: https://sendway.co.ke/privacy

== Installation ==

1. Install and activate the plugin.
2. Create a SendWay account at sendway.co.ke, then open **Developers** and create an API key.
3. In WooCommerce go to **Settings → Shipping → SendWay**, paste the key, then search for your collection address and pick it from the list.
4. Add **SendWay** as a shipping method in the shipping zone covering Kenya.
5. Save. Delivery updates are set up for you when your site is on https and your key has the webhooks:manage permission.

Start with a test key. Switch to a live key once you have placed a practice
order and are happy with it.

== Frequently Asked Questions ==

= Do I need a SendWay account? =

Yes. The plugin is a front end for the SendWay network — it needs an account to
price and book against. Test keys are self-service; live keys need your account
approved.

= What happens if SendWay is unreachable at checkout? =

No SendWay rate is offered and your other shipping methods carry on as normal.
Checkout is never blocked.

= Can a customer be charged one price and the parcel cost me another? =

The price shown comes from the same quote the booking uses, so they match. If
you add a handling fee it is added on top of the SendWay rate.

= Will one order ever be booked twice? =

No. Booking is keyed on the order id, so a retried status change or a second
press of the manual action replays the first result instead of creating another
parcel.

== Changelog ==

= 1.6.0 =
* Drop-off points are now listed nearest to your shop first, with how far each one is. If you have not chosen one, the nearest is picked for you instead of our office.
* The shop address now shows in both modes, because it is what the drop-off list is sorted by.
* Under the drop-off point you will find the agent's phone number and a link to directions in Google Maps.
* Each booked order shows where to drop the parcel, with directions and the agent's number, so whoever takes it there knows where to go.
* Checkout rates follow SendWay's volume pricing: pickup fees drop as the day's collection grows, so each booking refreshes the rate shown to the next customer.
* For now SendWay takes parcels up to 10 kg (Medium-Large), and no large items or bulk loads. Carts heavier than that, or with a large item or bulk goods, show no SendWay rate, so your other shipping methods stay available.
* Fixed: a staging site and a live site sharing one API key could have an order skipped as a repeat of the other site's order with the same number.

= 1.5.0 =
* You can now drop parcels at a SendWay point in Nairobi instead of waiting for a rider. Choose "I drop parcels at a SendWay point" under Collection point and pick the point. Our own office is listed first.

= 1.4.0 =
* Works with the WooCommerce Checkout block, the default checkout for new stores. Customers choose their pickup town or door address under the shipping address and see the SendWay price straight away.
* Choosing a pickup town fills in the Town / City and County fields, so customers do not type their town twice.
* The phone number is required at checkout while SendWay is connected, because the rider and the collection PIN both need it.
* The collection address search now loads on the settings screen. The address must be picked from the list, and the location is filled in for you instead of being typed.
* No SendWay rate is shown and nothing is booked until the collection address is confirmed, so prices are never worked out from the wrong place.
* The pickup phone is checked when you save, and "Book the parcel when an order is" only lists statuses where payment has cleared.
* The settings screen warns you when SendWay is not in a shipping zone, and is grouped into Connection, Collection point, At checkout, Booking and Delivery updates.
* Delivery updates are set up automatically when you save, with no webhook URL to copy or secret to paste.

= 1.3.0 =
* Door delivery in Nairobi. Customers choose "Collect in my town" or "Deliver to my door", search their address, and we check a rider can reach it before showing the rate.
* Bulk goods. Set "SendWay: bulk unit" (sack, carton or jerrycan) on a product, and orders of two or more units travel as a bulk load with volume discounts.
* Items SendWay prices by hand, such as large sofas, can now be quoted. Turn on "Items SendWay prices by hand" to offer SendWay at checkout as "price confirmed after you order". The plugin asks SendWay for a price when the order comes in, the price arrives as an order note, and you accept it from Order actions.
* New "Directions for the rider" setting under your collection address. Add a floor, shop number or landmark and it travels with every parcel, so riders find you faster.
* New "Phone for pickups" setting. The rider calls this number when collecting, and parcels are now booked under your shop's name.
* Cash-on-delivery orders: SendWay collects the order total from your customer and credits your SendWay wallet, less a 1.5% handling fee. You can switch this off under "Cash on delivery".
* When SendWay moves collection to another point in the same town, the order gets a note with the new point.
* Product dimensions now count. A light but bulky order is priced on its size, so the rate at checkout matches what is collected.
* Requires SendWay API from 27 October 2026.

= 1.2.0 =
* Fragile and large items. Tick "SendWay: fragile" on glassware and screens, or pick a large item (fridge, TV, sofa, mattress) on the product's Shipping tab. Large items are priced per item instead of by weight.
* The rate at checkout now includes cover for the order value, so it matches what the booking costs.
* Items SendWay prices by hand, such as big sofas or very valuable orders, no longer show a SendWay rate at checkout. The order note says why and who to call.
* Requires SendWay API from 24 October 2026.

= 1.1.0 =
* Address search in settings — type your collection address and pick it. No Google Maps account needed; the lookup runs on SendWay's key.
* The collection address is now checked against our service area as you pick it, so you find out immediately if a rider cannot reach you.
* Pickup-point picker at checkout is now a searchable modal instead of a long dropdown.
* The plugin now updates itself from new releases.

= 1.0.0 =
* First release: live rates, pickup-town picker, automatic booking, signed webhooks, and tracking on the order, in the account and in emails.
