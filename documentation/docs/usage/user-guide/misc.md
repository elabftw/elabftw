---
sidebar_position: 7
title: Miscellaneous
---

# Miscellaneous

## How to group Experiments into Projects?

There are several options:

1. Use Categories for Experiments: they are defined by an Admin and are common to the Team.
2. Use Tags/favorite Tags: User or Admin defined, depending on the Team settings (by default Users can create new Tags).
3. Use a Resource of Category "Project" and the link system to link Experiments to that Project.
4. Directly link Experiments together using the link system.


Tags let you organize one Experiment in several ways.

Imagine you have an Experiment which is:

- about "Protein MR73"
- using "Western blot"
- an external collaboration
- with "HEK cells"

Now if that Experiment was a file, you might want to store it in "Collaborations > Western Blot > MR73" maybe. Or "Project MR73 > Collaborations > HEK"?

But what if you have another one that is also using HEK cells but has nothing in common with the previous one. How would you go about looking for all the Experiments with HEK? And all the Experiments related to MR73 that involve a Western Blot?

In a traditional folder structure, you would need to search for it in almost each sub-folders.

Enter **Tags**.

### Tags

Tags are a way to label your Experiments (and database objects) with defined keywords and you can have as many as you want!

<figure>
  <img src="/img/tags-view.png" alt="tags-view." />
  <figcaption>Tags</figcaption>
</figure>

Now with the Experiments correctly tagged, finding them through different search angles becomes easy! You can search for one Tag or many Tags directly from the main page.

### Shared and personal folders

Open **Folders** on the Dashboard to browse your team's tags. Select a folder to see its subfolders and the active Experiments, Resources and templates you can read. Use the path above the list to go back up.

**Shared folders** shows the tags selected by the team administrators. Everyone in the team browses the same hierarchy. **My folders** includes all team tags and lets you arrange them independently. The same tag can have a different parent in each tree. Filtering by name searches both trees.

Next to **My folders**, choose **Edit** and drag one tag onto another. You can also select the tag, then select its destination or **Move to top level**. The whole branch moves. Choose **Browse** to open folders again. Your layout is saved automatically and only affects your account.

Team administrators can choose **Edit** next to **Shared folders**. Pick a tag and choose **Add** to publish it at the top level, then move it as above. The minus button removes a folder from the shared tree and moves its immediate children to the top level. The tag and personal layouts are preserved. Changes are saved once for the team and visible when members next open or refresh the explorer.

The explorer shows each entry in the deepest matching folder on each branch, independently in each tree. For example, place **Western blot** inside **Project MR73**. An Experiment tagged with both appears in **Western blot**. If you also tag it with **HEK cells** in a separate branch, it appears there too. All three tags remain searchable.

### Favorite Tags

Over time, you will have some Tags that become your favorites, as they are always the ones you look for for a set of Experiments.

Since version 4.2.0 it is possible to define "Favorite Tags" that will appear in the left pane of the page listing entries. It allows quick overview of related entries. You should try this feature, start by clicking the arrow on the left of the screen to toggle the left pane. Click the + button and start typing a Tag to add it to the list of Favorite Tags.

<figure>
  <img src="/img/favtags.png" alt="favtags" />
  <figcaption>Favorite tags.</figcaption>
</figure>

Note that if you use a "Favorite Tag" filter and then create an Experiment, it will be tagged automatically with that Tag.

### Using Projects

There is also another way to group Experiments together, that you can use along with Tags. It's using a Resource of Category: Project.

Go to the Admin Panel and create a Resource Category: "Project". Go to the Resources tab and create a new "Project" entry describing a group of Experiments, a project. Go to the Experiments tab and create an Experiment. In the field "Linked Resources", type the name of the project and click on the autocompletion field appearing, and press enter (or click outside). This Experiment is now linked to the project. So you can easily go to the project description from the Experiment, but more importantly, you can from the Project entry, click the "Show related" icon (chainlink) and display all Experiments linked to this project!

Make sure to create Experiments templates that already link to that Project so the link will always be here when the Experiment is created by a User.

### Using Categories
Among a Team, Users and Admins can define several Experiments Categories. It is a quick and easy way to group Experiments together.


## Sharing with external collaborators
If you want to share your results with an external collaborator, you have a few options:

### Option 1: Export and send
This option is pretty straightforward, you export your entry into a PDF or ZIP archive and send this by email or other means to your collaborator.

If course, this option has its limitations, and is not always the best suited approach, but works 100% of the time.

### Option 2: Allow anonymous access
It is possible to allow Anonymous access to an eLabFTW installation, but this functionality is disabled by default. The Sysadmin must check this parameter from the Sysconfig Panel:

<figure>
  <img src="/img/sysconfig-anonymous.png" alt="sysconfig-anonymous" />
  <figcaption>Registration and authentication configuration (Sysadmin panel).</figcaption>
</figure>

Then, Users will have the possibility to generate a link with an access key in its URL, from the **Who can view** section of the **Permissions** window of an entry:

<figure>
  <img src="/img/user-anonymous-link.png" alt="user-anonymous-link" />
  <figcaption>Link generation by a user.</figcaption>
</figure>

Sharing this link will give read access to the recipient. If the checkbox is unchecked, previously shared links become obsolete. Using this has the advantage that the recipient can follow the evolution of the results over time.

For this feature to work, the instance must be accessible from an external network.

### Option 3: Share with a user on the instance
You might want to share some entries with a specific user, group, or team present on the Instance. For that, click the **Permissions** button (share icon) in the toolbar of an entry:

<figure>
  <img src="/img/toolbar-permissions-btn.webp" alt="permissions button" />
  <figcaption>Display permissions for an entry.</figcaption>
</figure>

Each permission (**Who can view**, **Who can edit**...) has a **General access** setting in its top right corner, and a search input below it. Type the name of a Team, a User group or a user in the search input: each suggestion is tagged with its kind. Selecting one gives it access at once, and it appears below the input. Click the cross next to an entry to remove its access.

Adding a Team gives access to all the members of that Team. If you want to be more precise, you can select a User group, or a single user.

The changes are saved as soon as they are made.

## Search tips and quirks

### Simple search

The simple search field searches the following content of experiments and resources:

- Title
- Main text
- eLabID
- Custom field values, including fields with multiple values

Custom field names, descriptions, available options, and other metadata settings are not searched.

How a search term is matched depends on where it is searched:

- **Title**: the search term can appear anywhere in the title, including in the middle or at the end of a word.
- **eLabID**: the search term must match the start of the eLabID. Pasting the full eLabID, or only its beginning, finds the entry.
- **Main text and custom field values**: the search uses full-text word matching, where search terms are treated as word prefixes, meaning that a term can only match from the beginning of a word.

For example, with an experiment titled `Microscope calibration` whose main text mentions `chemistry`, searching for:

- `scope` will match, because `scope` appears in the title;
- `chem` will match, because a word of the main text begins with `chem`;
- `istry` will not match, because `istry` is only found in the middle of a word of the main text.

In other words, the title supports substring search, while the main text and custom field values do not: they cannot be searched for arbitrary sequences of characters located in the middle or at the end of a word.

A substring is simply a sequence of characters that appears anywhere inside a word. For example, `scope` is a substring of `microscope`, because the letters scope appear at the end of that word.

This behavior is intentional and is used to improve search performance. Prefix-based full-text searches can use the database full-text index efficiently, whereas arbitrary substring searches generally cannot and would require much more expensive scans of the stored text, especially on installations containing a large number of entries. Titles are short and indexed separately, so they can be searched for substrings without this cost.

When several words are entered, each word is treated as a search token and, for the main text and custom field values, all tokens must be present in the matching entry. For the title, the search term is matched as a whole, spaces included.

For example:

- cell culture

will search for entries containing a word beginning with cell and a word beginning with culture, as well as entries whose title contains `cell culture`.

#### Order of the results

The results of a simple search are sorted by relevance rather than by the sort order selected on the page:

1. entries whose title is exactly the search term;
2. entries whose title begins with the search term;
3. entries whose title contains the search term, shorter titles first;
4. entries that only match in the main text, eLabID or custom field values.

Within each group, the most recently modified entries come first. Pinned entries are not moved to the top of the results. The comparison with the title ignores case and accents, so `quantum` is an exact match for `Quantum`.

#### Other identifiers

The simple search also recognizes an exact custom ID when the search term corresponds to one.

Very short search terms (one or two characters) receive special handling because they cannot normally be used by the full-text index. In that case, eLabFTW also performs a substring search against the date and custom field values.
