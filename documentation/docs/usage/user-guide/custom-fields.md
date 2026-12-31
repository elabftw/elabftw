---
sidebar_position: 4
title: Custom fields
---

# Custom fields (metadata column)

This page describes the usage of the custom fields attached to experiments or resources (and their templates).

## Description

Custom fields are a way to add inputs (text, date, dropdown menus, etc...) to your entries. Internally, it corresponds to the `metadata` column in the database and is stored in JSON.

Having these key/value elements allow you to then search for a particular value. For example, you can have a custom field: Temperature, which only allows a value of type Number, and can then do a search such as: "search all experiments where temperature is equal to 12".

## Getting started

Let's try it on an Experiment. Create a new experiment, and scroll down (in edit mode) to the "Custom fields" part.

Click "Add field", a modal window will appear.

<figure>
  <img src="/img/custom-field-builder.webp" alt="custom-field-builder" />
  <figcaption>Custom field builder.</figcaption>
</figure>

If you want your new inputs to appear in groups, you can click "Manage field groups" and the "Add group" button to add a new group of inputs. Or select an existing group from the dropdown menu.

Then you can select which type of input you want for your custom field. You are free to add as many as you want, of different types. It is most useful to define them in the Templates, so when creating an entry, all the required inputs are already present.


### Example with dropdown menu

Let's select "Dropdown menu" for our example. Enter a name for this input, optionally a description and at least 2 entries to select from.

<figure>
  <img src="/img/extra-fields-dropdown.png" alt="custom-fields-dropdown" />
  <figcaption>Custom field dropdown.</figcaption>
</figure>

Then click save and the new input (custom field) will appear right under the "Save" and "Save and go back" buttons:

<figure>
  <img src="/img/extra-fields-view.png" alt="custom-fields-view" />
  <figcaption>Custom field view.</figcaption>
</figure>

### Example with number and units

In our second example, we will add an input of type `number` with several choices for the units. This is how it looks like:


<figure>
  <img src="/img/extra-fields-number.png" alt="custom-fields-number" />
  <figcaption>Custom field number.</figcaption>
</figure>

Then click save and the generated input will accept only numbers, and a dropdown menu with a list of available units will be appended to the input:

<figure>
  <img src="/img/extra-fields-number-view.png" alt="custom-fields-number-view" />
  <figcaption>Custom field number view.</figcaption>
</figure>


## Advanced use

Keep in mind that what the builder menu will do for you is simply create some JSON code and store it in the `metadata` attribute of the entry. You are free to edit this JSON code from the editor, in the **JSON** tab of the **Editors** section.

<figure>
  <img src="/img/json-editor-mode.png" alt="json-editor-mode" />
  <figcaption>JSON editor.</figcaption>
</figure>

## Positions
In order to assign a particular position to the inputs, you can drag them around.

If you are using the API, use the `position` key, with a number as the value. The inputs will then be ordered based on this value. Lowest value being on top. Groups are shown in the position they are defined.

## Removing an input
If you wish to remove an input, click the trash icon present in edit mode on the right side of the input block.

## Example code

This will allow you to copy/paste easily the following code block into the editor (once the editor's mode is set to "Code"):

~~~javascript
{
  "extra_fields": {
    "End date": {
      "type": "date",
      "value": "2021-06-09",
      "position": 1
    },
    "Magnification": {
      "type": "select",
      "value": "20X",
      "options": [
        "10X",
        "20X",
        "40X"
      ],
      "position": 2
    },
    "Pressure (Pa)": {
      "type": "number",
      "value": "12",
      "position": 3,
      "blank_value_on_duplicate": true
    },
    "Wavelength (nm)": {
      "type": "radio",
      "position": 4,
      "value": "405",
      "options": [
        "488",
        "405",
        "647"
      ]
    },
    "Sample labels": {
      "type": "text",
      "position": 5,
      "allow_multi_values": true,
      "value": [
        "control",
        "replicate 1"
      ]
    }
  }
}
~~~

Now click Save and scroll up a bit. Above the Steps you should now see five new inputs under the "Custom fields" header. When they are modified, the change is saved immediately.


<figure>
  <img src="/img/extra-fields.png" alt="custom-fields" />
  <figcaption>Custom fields.</figcaption>
</figure>


And if you're looking for all entries that have the status "Need reorder" you can do so from the search page!

## Schema description

In order to be processed by eLabFTW, the JSON contained in `metadata` must be in a particular format. It looks like this:

~~~bash
{
 "extra_fields": {
   "Some custom field name": {
     "type": "date",
     "value": "2023-06-23",
     ...
   }
 },
 "elabftw" {
   "display_main_text": false,
   "extra_fields_groups": [
     { "id": 1, "name": "Some group" },
     { "id": 2, "name": "Another group" },
   ]
 }
}
~~~

In the `extra_fields` key object, you'll find all the extra fields. The name is the object key, and then it contains properties (described below).

The `elabftw` key is a special key to hold the groups or if we want to display the main text.

The rest will be ignored by eLabFTW, so you can have other things in there, too.

## Extra fields objects

Here is a list and description of the properties that `extra_fields` objects can have:

### value (required)
The field that will hold the selected/input value. You can set a default value here or leave it empty. It is the only required attribute for an `extra_field`. A single-value field stores a string or number.

When `allow_multi_values` is `true`, `value` is stored as an array of strings or numbers. For example, a multi-value text field can use `"value": ["first", "second"]`. Use an empty array (`"value": []`) when the field has no values. Arrays are rejected for fields that do not enable `allow_multi_values`.

### type (optional)

#### checkbox
A box to check. A Step might be a better option here.

#### date
A date input.

#### datetime-local
A date and time input.

#### email
An email input: only a valid email address will be accepted.

#### number
A text input that only accepts a number as the value.

#### radio
A radio input similar to select but all options are immediately visible.

#### select
A dropdown element with options to choose from.

#### text
The default value if omitted. Use it for a short text.

#### time
A time input.

#### url
A text input that only accepts a valid URL. In view mode, the link will be clickable. By default, the link will open in a new tab. Add `"open_in_current_tab" : true` to make it open in the current tab.

#### options (for type = select)
An array of strings (`[]`) with different options for the dropdown element.

### allow_multi_values
A `boolean` attribute, which defaults to `false`, for allowing any custom field type to hold multiple values. The `value` property is stored as an array when enabled. Dropdown fields use a native multi-select input; other field types display repeatable inputs that can be added or removed individually.

### value_labels
An optional array of strings, aligned by index with the `value` array of a multi-value field. For example, `"value": ["A", "B"]` and `"value_labels": ["Sample A", "Sample B"]` give each value its own label. Empty strings and missing entries leave the corresponding value unnamed; use `null` or omit `value_labels` when no labels are needed.

For repeatable inputs, edit the label in the `Name` input above each value. Removing a row removes its label with it. Read-only fields display labels without editable controls. Labels also appear above their values in the view page and PDF export.

### required
A `boolean` attribute to indicate that filling this field is required. Please note that this won't prevent a user from leaving the page even if the value is empty. It will indicate visually that a value is required but won't block the workflow.

### description
A `string` attribute that will be displayed under the name of the field.

### units (for type = number)
An array (`[]`) with different units for the units dropdown element. Requires a `unit` attribute to store the selected unit.

### unit
An attribute used to store the selected unit, will be updated with a change from the `units` generated dropdown menu.

### position
Add a number as a value to correctly order the custom fields how you want them.

### blank_value_on_duplicate
Set to `true` for the value to be blanked when the entity is duplicated.

### group_id
A number corresponding to the `id` of a group defined in the `elabftw.extra_fields_groups` object. Groups are defined as an array of objects with `id` and `name` properties.

### field_name_ontology

Enable **Annotate this field with an ontology term** to copy the field name into **Term**. If the field has no name yet, selecting a suggestion uses its label as the field name. A name that is already set is not replaced, and you can edit it without changing the selected term. Two fields of the same entry cannot have the same name. Each suggestion shows the ontology and provider in brackets and the term identifier in parentheses. To narrow the results, filter by provider, ontology or both. Clear both filters to search all ontologies again. The field stores the ontology of the selected term.
An object describing the meaning of the field with a term from an ontology: `{"ontology": "so", "iri": "http://purl.obolibrary.org/obo/SO_0000296", "label": "origin_of_replication"}`. The `iri` is the durable identifier of the term: it does not change if the name of the field changes, so fields with different names in different templates or teams can share the same meaning. It can be used with any field type.

### value_ontology (for type = text)
An object making the field accept only terms of an ontology: `{"ontology": "go", "root_iri": "http://purl.obolibrary.org/obo/GO_0005575", "root_label": "cellular_component"}`. `root_iri` and `root_label` are optional: with them, only descendants of that term are suggested. Typing in the field suggests matching terms, and only a selected term is saved. The term label is stored in `value` and its IRI in `value_iri`.

The server checks that a value set on its own (action `updatemetadatafield`) comes with a well-formed IRI. It does not ask the ontology service if the IRI exists, belongs to this ontology or matches the label. This is not checked either when the whole metadata is replaced, and an import can store a label without an IRI. Do not rely on this setting to validate values sent through the API.

### option_iris (for type = select and radio)
An array of term IRIs, in the same order as `options`. Use an empty string for an option that is not an ontology term. When an option is selected, its IRI is stored in `value_iri`.

### value_iri
The IRI of the ontology term selected as value. For a field with `allow_multi_values`, it is an array with one IRI per value, in the same order as `value`. It is set by eLabFTW and returned by the API with the rest of the metadata.

### Ontology providers
Terms are searched with an [OLS4](https://www.ebi.ac.uk/ols4/) compatible service. The Sysadmin defines the available services in the Sysconfig panel (Server tab), such as the public EMBL-EBI service (`https://www.ebi.ac.uk/ols4`) or an on-premise instance. No service is configured by default: ontology search is not available until the Sysadmin adds one. Every team can use all configured providers. Unfiltered searches send the query to each service, including public services. Do not add external providers if search terms must stay internal. For text fields, an optional `value_ontology.provider_id` restricts future value searches to that provider on this instance. Requests go through the eLabFTW server, which caches the results. The service is only needed to search terms: an icon marks annotated names and values, and the IRI is printed in PDF exports. The API returns the stored IRIs and labels.

The development of this feature was funded by the Deutsche Forschungsgemeinschaft (DFG, German Research Foundation) under Germanys Excellence Strategy – EXC 2051 – Project-ID 390713860 and Thüringer Ministeriums für Bildung, Wissenschaft und Kultur (Thuringian Ministry for Education, Science and Culture) via Thüringer Kompetenznetzwerks Forschungsdatenmanagement (TKFDM, Thuringian Competence Network for Research Data Management).

## elabftw object

Another object, with key `elabftw` is used to define some parameters.

### extra_fields_groups
An array of objects that have an `id` and `name` and correspond to groups.
