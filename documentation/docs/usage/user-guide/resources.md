---
sidebar_position: 3
title: Resources
---

# Resources

Resources are similar to Experiments, but serve a different purpose: listing and organizing *things* that are used in Experiments.

Many of the options on the Resource entry are the same as those for an Experiment entry.
<figure>
  <img src="/img/resources-menu.webp" width="750" alt="Resources menu" />
  <figcaption>Resources dropdown menu.</figcaption>
</figure>

## Resource Categories

Resource Categories can be defined at the team level from the "Resource Categories" page available in the Resources dropdown menu. You can, for example, define categories such as:

* Antibodies
* Microscopes
* Plasmids
* Drugs
* Chemicals
* Equipment
* Projects

Once you have Resource Categories (which are composed of a name and a color), you can create a Resource Template with that category assigned. This allows you to have several Resource Templates for a given category.

For instance, in the Resource Category "Antibodies", you might want a Resource Template for "Primary Antibody" and one for "Secondary Antibody". It's also fine to keep a one-to-one relationship between Resource Templates and Resource Categories.

Resources default permissions allow anyone from the Team to edit them, but you are free to configure them differently from their Template.

## Imports

Look at the [Importing data](../import-export.md#importing-data) section to learn how to import your Resources from a spreadsheet file or through the API.

## Links
Once you have your Resources present, you can mention them in your Experiments by typing `#` and their title, and selecting the proposed autocompletion, or use directly the Link system to link them to an Experiment.
See [Links](./experiments.md#linked-resourcesexperiments) section.

Furthermore, Resources can be made bookable, see section below.


## Booking Resources

Configure booking rules for a resource from its own page. To create a reservation, see [Booking a resource in the Scheduler](./scheduler.md#booking-a-resource).

### Making a Resource bookable

Resources are not bookable by default. Open the resource's page and click `Make bookable` next to its status. In the `Booking` tab, turn on `Allow booking this resource` and click `Save`. Once bookings are enabled, click `Booking settings` next to the status to edit the resource's booking rules.

<figure>
  <img src="/img/make-resource-bookable.webp" width="450" alt="Booking settings button next to the resource status" />
  <figcaption>Open Booking settings next to the resource status.</figcaption>
</figure>

<figure>
  <img src="/img/booking-settings-booking.webp" width="750" alt="Booking tab with Allow booking this resource enabled" />
  <figcaption>Enable bookings from the Booking tab.</figcaption>
</figure>

### Restricting booking days and hours

In the `Booking` tab, turn on `Restrict booking days and hours` to set a weekly schedule. Each day has a switch: a day that is turned off is unavailable all day. For each available day, set one or more time slots, for instance 08:00 to 12:00 and 14:00 to 18:00 to close during lunch. Use `+` to add a slot, `×` to remove one, and the copy button to apply the slots of a day to the other available days. The slots of a day cannot overlap, and a slot cannot span midnight.

A booking must start and end on the same day, within one of the slots of that day. Touching slots count as one: with 08:00 to 12:00 and 12:00 to 14:00, a booking from 11:00 to 13:00 is accepted. A booking may end exactly at closing time. These rules apply to all users, including team admins and approvers, and to every occurrence of a recurring booking. Changes to these settings leave existing bookings unchanged.

On the Scheduler page, when every resource selected in the search bar has a weekly schedule, the times when none of them can be booked are greyed out. The hours are those of the server's time zone.

<figure>
  <img src="/img/booking-settings-hours.webp" width="750" alt="Booking tab with the weekly schedule and the time slots of each day" />
  <figcaption>Set the days and time slots when the resource can be booked.</figcaption>
</figure>

### Requiring approval for bookings

In the `Booking` tab, turn on `Require approval for bookings` and select one or more approvers. Search by name or email. You can select any user on the instance, including users from other teams. Team admins can approve bookings for the resource if they are designated as approvers.

Pending requests hold their time slots, and overlapping bookings are disabled while approval is required. Designated approvers can book without waiting for approval. Turning off approval leaves pending requests in place. See [Booking requests](./scheduler.md#booking-requests) for the workflow.

<figure>
  <img src="/img/booking-settings-approval.webp" width="750" alt="Booking tab with Require approval for bookings enabled and the Approvers field visible" />
  <figcaption>Choose who can approve requests for the resource.</figcaption>
</figure>

### Limits and cancellation

Open the `Limits & cancellation` tab to control whether slots can overlap and whether users can book slots in the past. You can set the maximum duration of a slot, the maximum number of future bookings per user, and how far in advance the resource can be booked. Set a booking limit to `0` to leave it unrestricted.

Under `Cancellation rules`, choose whether users can cancel a booking and how many minutes before its start they must cancel.

<figure>
  <img src="/img/booking-cancellation.webp" width="750" alt="Limits & cancellation tab" />
  <figcaption>Set limits and cancellation rules for the resource event.</figcaption>
</figure>

### Booking costs

Open the `Costs` tab to set the hourly rate with and without taxes and select a currency. The Scheduler uses these rates to calculate booking costs for its CSV export.

<figure>
  <img src="/img/booking-costs.webp" width="750" alt="Costs tab with hourly rates and currency" />
  <figcaption>Set hourly booking rates and currency for the resource.</figcaption>
</figure>

### Adjusting booking permissions

When a Resource is bookable, a new permission appears: "Can book":

<figure>
  <img src="/img/can-book-setting.webp" width='750' alt="can book settings" />
  <figcaption>Modify booking permissions.</figcaption>
</figure>

By default, it will match the `Visibility` permission of the entry, but it can be adjusted to fine-tune who exactly has access to this Resource for booking it.

## Making a Resource procurable

Resources are not procurable by default. To enable procurement for a resource, you must configure its procurement parameters.

Open the resource you want to make procurable and click the Modify procurement parameters button in the toolbar.

<figure>
  <img src="/img/resources-make-procurable.webp" width="650" alt="Make a resource procurable" />
  <figcaption>Make a resource procurable.</figcaption>
</figure>

In the dialog that opens, enable the procurement option and configure the available procurement settings as needed. Once saved, the resource will be available in the procurement system.

Once procurement is enabled, clicking the same button again will open the procurement modal, allowing you to place an order for the item.

<figure>
  <img src="/img/resources-proc-request.webp" width="450" alt="Place an order" />
  <figcaption>Place an order for your item.</figcaption>
</figure>

After an order is submitted, a confirmation message is displayed on the resource page to inform the requester that the procurement request has been recorded.

<figure>
    <img src="/img/resources-proc-made.webp" width="900" alt="Procurement request confirmation message" />
    <figcaption>A confirmation message is displayed after placing a procurement request.</figcaption>
</figure>

Procurement requests can then be managed from the Team page under the **Procurement requests** tab, where team members can review pending requests, track quantities, and update their status.

<figure>
    <img src="/img/resources-proc-team-page.webp" width="900" alt="Procurement requests management page" />
    <figcaption>Manage procurement requests from the Team page.</figcaption>
</figure>

<figure>
    <img src="/img/resources-proc-change-state.webp" width="300" alt="Change state of procurement request" />
    <figcaption>Change state of the procurement request.</figcaption>
</figure>
