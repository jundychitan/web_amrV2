# AMR Web Portal — User Manual

This manual covers every screen of the AMR (Automatic Meter Reading) web portal and what each button, link and field on it does. [Section 7](#7-load-profile-portal) covers the separate **Load Profile portal** (web_lpV2), which shows the interval (load-profile) data that the gateways upload.

> **About the screenshots.** The screenshots come from a test copy of the portal with made-up demo data: the sites *Northgate Mall*, *Riverside Plaza* and *Harbor Tower Offices*, gateways `GW-0001`…`GW-0004` and meters `NGM-M001`… Your live system shows your own sites, gateways and meters.
> Orange numbered circles (①, ②, …) on a screenshot match the numbered rows in the table under it.

---

## Contents

1. [Getting started](#1-getting-started)
   - [1.1 Logging in](#11-logging-in)
   - [1.2 The main screen and navigation bar](#12-the-main-screen-and-navigation-bar)
   - [1.3 User roles and what each can do](#13-user-roles-and-what-each-can-do)
   - [1.4 Common table controls](#14-common-table-controls)
   - [1.5 Common pop-up form buttons](#15-common-pop-up-form-buttons)
2. [Maintenance menu](#2-maintenance-menu)
   - [2.1 Site Management](#21-site-management)
   - [2.2 Gateway Management](#22-gateway-management)
   - [2.3 Meter Management (per site)](#23-meter-management-per-site)
   - [2.4 Unassigned Meters](#24-unassigned-meters)
   - [2.5 Gateway Upload](#25-gateway-upload)
   - [2.6 Meter Model Management](#26-meter-model-management)
   - [2.7 Meter Upload](#27-meter-upload)
   - [2.8 User Management](#28-user-management)
3. [Reports menu](#3-reports-menu)
   - [3.1 Raw Data](#31-raw-data)
   - [3.2 KW Demand](#32-kw-demand)
   - [3.3 KWh Consumption](#33-kwh-consumption)
   - [3.4 Location](#34-location)
   - [3.5 SAP](#35-sap)
   - [3.6 Meter List](#36-meter-list)
   - [3.7 As Built Plan](#37-as-built-plan)
4. [Account menu](#4-account-menu)
   - [4.1 Account Settings](#41-account-settings)
   - [4.2 Logout](#42-logout)
5. [Status indicators and messages](#5-status-indicators-and-messages)
6. [Troubleshooting / FAQ](#6-troubleshooting--faq)
7. [Load Profile portal](#7-load-profile-portal)
   - [7.1 Logging in and navigation](#71-logging-in-and-navigation)
   - [7.2 Load Profile Status](#72-load-profile-status)
   - [7.3 Load Profile (file list and viewer)](#73-load-profile-file-list-and-viewer)
   - [7.4 Load Profile Logs report](#74-load-profile-logs-report)
   - [7.5 Using the report on a phone](#75-using-the-report-on-a-phone)
   - [7.6 Logout](#76-logout)
   - [7.7 Load Profile troubleshooting](#77-load-profile-troubleshooting)

---

## 1. Getting started

### 1.1 Logging in

Open the portal address in a web browser (for example `https://<your-server>/amr/`). The login page appears.

![Login page](images/01-login.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Username** | Type the username your administrator gave you. |
| 2 | **Password** | Type your password. The characters are hidden. |
| 3 | **Login** | Checks your username and password and opens your home screen. |

If the username or password is wrong, the page shows **"Incorrect username/password."** above the fields:

![Login error](images/02-login-error.png)

**One session per account.** An account can only be logged in from one browser at a time. If you see *"This account is already logged in. Please log out from the other terminal first."*, log out from the other computer or browser, or wait for that session to expire, then try again. If you see *"Session Expired!"*, log in again.

### 1.2 The main screen and navigation bar

After you log in, the portal opens on the **Site Management** list (section 2.1). The navigation bar at the top of every page has three menus:

![Home screen and navigation bar](images/03-home.png)

| # | Menu | What it does |
|---|------|--------------|
| 1 | **Maintenance ▾** | Opens the setup screens for sites, gateways, meters, meter models, uploads and users. |
| 2 | **Reports ▾** | Opens the reading, demand, consumption, billing (SAP) and meter list reports. |
| 3 | **Hi *username*! ⚙** | Opens your account menu: **Account Settings** and **Logout**. |

The DEC logo at the top left is a decoration only. It is not a link.

**Maintenance menu (Admin)**

![Maintenance menu](images/04-menu-maintenance.png)

| Menu item | Goes to |
|-----------|---------|
| Site Management | [2.1](#21-site-management): list, add and edit sites |
| Gateway Management | [2.2](#22-gateway-management): list, add and edit gateways (RTUs) |
| Gateway Upload | [2.5](#25-gateway-upload): bulk-import gateways from Excel |
| Meter Model Management | [2.6](#26-meter-model-management): meter models and configuration files |
| Meter Upload | [2.7](#27-meter-upload): bulk-import meters from Excel |
| User Management | [2.8](#28-user-management): portal users and their site access |

**Reports menu**

![Reports menu](images/05-menu-reports.png)

| Menu item | Goes to |
|-----------|---------|
| Raw Data | [3.1](#31-raw-data): every reading logged by one meter |
| KW Demand | [3.2](#32-kw-demand): demand chart (15-minute or hourly) |
| KWh Consumption | [3.3](#33-kwh-consumption): consumption chart (hourly or daily) |
| Location | [3.4](#34-location): consumption of every meter in a site over a date range |
| SAP | [3.5](#35-sap): monthly billing reading file for SAP |
| Meter List | [3.6](#36-meter-list): meter master list per SAP or per physical location (hover text: *"Meter List SAP Master List/ Per Physical Location"*) |
| As Built Plan | [3.7](#37-as-built-plan): installed gateways and meters per site |

**Account menu**

![Account menu](images/06-menu-user.png)

| Menu item | What it does |
|-----------|--------------|
| Account Settings | [4.1](#41-account-settings): change your password |
| Logout | [4.2](#42-logout): end your session |

### 1.3 User roles and what each can do

Each user has one role, set in [User Management](#28-user-management). The role decides which menus appear and whether you can change data.

| Capability | Admin | OM (Operations Analyst/Manager) | BA (BAO/BAM) | RE (Resident Engineer) |
|---|:-:|:-:|:-:|:-:|
| Site Management: view | ✔ | ✔ | ✔ | ✔ |
| Sites / meters: add, edit, delete | ✔ | ✔ | ✔ | — (view only) |
| Gateway Management: edit, Update CSV/Location toggles | ✔ | ✔ | ✔ | — |
| Gateway Remote SSH / Force LP toggles | ✔ | — | — | — |
| Gateway Upload, Meter Upload | ✔ | — | — | — |
| Meter Model Management | ✔ | — | — | — |
| User Management | ✔ (all roles) | ✔ (OM, BA, RE users) | — | — |
| All reports | ✔ | ✔ | ✔ | ✔ |
| Sites visible | All sites | Sites assigned to the user | Sites assigned to the user | Sites assigned to the user |

Example home screen for a BA user. The Maintenance menu only contains **Site Management**:

![BA home screen](images/95-home-ba.png)

### 1.4 Common table controls

Most list screens use the same table layout. The Site Management screenshot below shows the controls you will see on every list.

![Common table controls](images/10-site-list.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **[ ←Back ]** | Returns to the page you came from. |
| 2 | **[ +Add ]** | Opens an empty pop-up form for adding a new record. |
| 3 | **Show *N* entries** | Sets how many rows each page shows (10, 25, 50 or 100). |
| 4 | **Search** | Filters the table as you type. It matches any column. |
| 5 | **Clear Last Search** | The table remembers your last search and page. This button clears that saved search and reloads the full list. |
| 6 | **Column headers** | Click a header to sort by that column. Click again to reverse the order. |
| 7 | **Row selector (radio button)** | Selects a row and opens its edit form (see 1.5). |
| 8, 9 | **Row action buttons** | Open related records. The buttons differ per page and are described in each section. |
| 10 | **Previous / page numbers / Next** | Move between pages of results. |

### 1.5 Common pop-up form buttons

**+Add** and the row selectors open a pop-up form. The buttons at the bottom depend on whether you are adding a new record or editing an existing one:

| Button | Appears when | What it does |
|--------|--------------|--------------|
| **Save** | Adding | Validates the form and creates the record. A message appears at the top of the form. |
| **Update** | Editing | Saves your changes to the selected record. |
| **Delete** | Editing | Asks you to confirm, then deletes the selected record. |
| **Reset Password** | Editing a user | Resets that user's password (see 2.8). |
| **Clear** | Both | Empties every field so you can start again. |
| **Close** / **X** | Both | Closes the pop-up without saving. |

The bottom of an edit form also shows **Created By / Date Created / Modified By / Date Modified**, so you can see who last changed the record.

---

## 2. Maintenance menu

### 2.1 Site Management

**Menu:** Maintenance → Site Management. This is also the home page after login.

A *site* is a building or establishment, such as a mall or office tower. Each site groups its gateways and meters.

![Site Management list](images/10-site-list.png)

**Columns**

| Column | Meaning |
|--------|---------|
| # | Row number |
| Company Code | Company number the site belongs to |
| Business Entity | Business entity code. Several sites can share one entity. |
| Site Code | Short code that identifies the site. Gateways and reports use this code. |
| Site Description | Full site name |
| Type | Building type: **Mall** or **CPG** / **Office** |
| Cut Off | Day of the month used as the billing cut-off |
| Valid From / Valid To | Settlement validity dates from SAP. `0000/00/00` means no dates are set. |
| Status | **ONLINE** (green) if the site sent data in the last 24 hours, otherwise **OFFLINE** (red). Hover over the status to see the last log time. |

**Buttons and links**

| # | Control | What it does |
|---|---------|--------------|
| 1 | **[ ←Back ]** | Returns to the previous page. |
| 2 | **[ +Add ]** | Opens the empty **Site** form to create a new site. |
| 3–6, 10 | Table controls | See [1.4](#14-common-table-controls). |
| 7 | **Row radio button** | Opens the **Site** form filled in with this site's details, ready to edit. |
| 8 | **Gateway** | Opens [Gateway Management](#22-gateway-management) filtered to this site. |
| 9 | **Meters** | Opens [Meter Management](#23-meter-management-per-site) for this site. |

#### Adding a site — *+Add*

![Add site form](images/11-site-add.png)

| Field | Description |
|-------|-------------|
| Business Entity | Entity code. Hover over the label for help: sites under the same entity can share it. |
| Building Type | Choose **MALL** or **CPG**. |
| Cut Off | Billing cut-off day. |
| Site Code | Unique code for the site. Gateways are grouped by this code. |
| Site Description | Full name of the site. |
| Device IP Address Range | IP range used by gateways at the site (optional). |
| Subnet Mask | Network mask for the site's gateways. |
| Gateway | Default network gateway (router) IP address. |

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Save** | Creates the site. |
| 2 | **Clear** | Empties all fields. |
| 3 | **Close** | Closes the form without saving. |

#### Editing or deleting a site — *row radio button*

![Edit site form](images/12-site-edit.png)

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Update** | Saves your changes to this site. |
| 2 | **Delete** | Asks for confirmation, then deletes the site. |
| 3 | **Clear** | Empties the fields. |
| 4 | **Close** | Closes the form without saving. |

---

### 2.2 Gateway Management

**Menu:** Maintenance → Gateway Management (shows all gateways), or the **Gateway** button on a site row (shows only that site's gateways).

A *gateway* (also called an RTU) is the data-logger device installed on site. It reads the meters and sends their readings to the server.

![Gateway Management list](images/20-gateway-list.png)

**Columns**

| Column | Meaning |
|--------|---------|
| Serial # | Gateway serial number. Click it to open the edit form. |
| IP Address | Gateway IP address. **Click it to open the gateway's own web page in a new tab.** This only works from a network that can reach the gateway. |
| MAC Address | Hardware address the gateway uses to identify itself to the server |
| Site Code | Site the gateway belongs to |
| Physical Location / Description | Where the gateway is installed |
| Firmware Ver. | Software version the gateway last reported |
| Status | **ONLINE** if the gateway reported in the last 24 hours, otherwise **OFFLINE**. Hover to see the last update time. |

**Buttons, links and toggles**

| # | Control | What it does |
|---|---------|--------------|
| 1 | **[ ←Back ]** | Returns to the previous page. |
| 2 | **[ +Add ]** | Opens the empty **Gateway Properties** form. |
| 3 | **[ Site List ]** | Goes to [Site Management](#21-site-management). |
| 4 | **[ Offline Gateway ]** | Opens a pop-up listing every gateway that is currently offline (see below). |
| 5 | **Row radio button** | Opens the gateway's edit form. |
| 6 | **IP Address link** | Opens the gateway's local web interface in a new browser tab. |
| 7 | **Status** | ONLINE/OFFLINE indicator (display only). |
| 8 | **Update CSV** — ON/OFF | Click to switch. When **ON**, the gateway downloads its updated meter list (meter ID, configuration file, Modbus address) the next time it checks in, then the server switches the flag back to **OFF**. Turn it on after adding or changing meters on that gateway. |
| 9 | **Update Location** — ON/OFF | Click to switch. When **ON**, the gateway downloads its site/location code on its next check-in, then the flag resets. Turn it on after moving a gateway to another site. |
| 10 | **Remote SSH** — ON/OFF | *(Admin only)* Click to switch. Asks the gateway to open a remote support (SSH) connection. Leave it **OFF** when you are not doing remote maintenance. |
| 11 | **Force LP** — ON/OFF | *(Admin only)* Click to switch. Forces the gateway to re-send its load-profile data. Use it to fill gaps after an outage. |
| 12 | **Meters** | Opens [Meter Management](#23-meter-management-per-site) filtered to the meters connected to this gateway. |

> **Tip.** **ON** shows in green and **OFF** in red. Each click switches the flag and refreshes the table.

#### Gateway list for one site

The **Gateway** button on a site row opens the same screen filtered to that site:

![Gateway list for one site](images/24-gateway-site.png)

#### Adding a gateway — *+Add*

![Add gateway form](images/21-gateway-add.png)

| Field | Description |
|-------|-------------|
| Gateway Serial No. | Serial number printed on the gateway |
| IP Address | Gateway IP address on the site network |
| MAC Address | Gateway MAC address, for example `B8:27:EB:00:00:01`. It must be unique. |
| IDF Number / IDF Port | Network closet (IDF) and switch port the gateway is plugged into |
| Physical Location | Where the gateway is installed |
| Gateway Description | Free-text description |
| Connection Type | Ethernet or another connection type |
| Site | Site the gateway belongs to |

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Save** | Creates the gateway. |
| 2 | **Clear** | Empties all fields. |
| 3 | **Close** | Closes the form without saving. |

#### Editing or deleting a gateway — *row radio button*

![Edit gateway form](images/22-gateway-edit.png)

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Update** | Saves the changes. |
| 2 | **Delete** | Asks for confirmation, then deletes the gateway. |
| 3 | **Clear** | Empties the fields. |
| 4 | **Close** | Closes the form without saving. |

#### Offline Gateway pop-up

![Offline gateway pop-up](images/23-gateway-offline.png)

The pop-up lists each offline gateway with its site, serial number, location, IP, MAC, firmware, how long it has been offline, and the time of its last update.

| # | Button | What it does |
|---|--------|--------------|
| 1 | **DOWNLOAD** | Downloads the list as an Excel file (`Offline-gateways.xlsx`). |
| 2 | **Close** | Closes the pop-up. |

---

### 2.3 Meter Management (per site)

**Open it from:** the **Meters** button on a site row (Site Management) or on a gateway row (Gateway Management).

The header shows the selected site's Business Entity, Site Code, Site Name and, when you came from a gateway, that gateway's IP, serial number and MAC.

![Meter Management list](images/30-meter-list.png)

**Columns:** Measuring Point · Meter ID · Description (tenant/utility) · Gateway · Role · Status · Last Reading Date · SAP fields (Creation Date/By, Last Change On/By) · View · Edit · Delete.

| # | Control | What it does |
|---|---------|--------------|
| 1 | **[ ←Back ]** | Returns to the previous page. |
| 2 | **[ +Add ]** | Opens the empty **Meter Properties** form. |
| 3 | **[ Gateway List ]** | Opens Gateway Management for this site. |
| 4 | **[ Unassigned Meters ]** | Opens [meters at this site that have no gateway](#24-unassigned-meters). |
| 5 | **[ Offline Meters ]** | Opens a pop-up listing this site's meters that have not reported recently (see below). |
| 6 | **View** (eye icon) | Opens **Meter Information**, a read-only view of every detail of the meter, including its SAP data. |
| 7 | **Edit** (pencil icon) | Opens **Meter Properties** filled in with this meter's details. |
| 8 | **Delete** (trash icon) | Asks for confirmation, then deletes the meter. |

#### Adding a meter — *+Add*

![Add meter form](images/31-meter-add.png)

| Field | Description |
|-------|-------------|
| Serial Number | Meter ID / serial number. It must be unique. |
| Description | Tenant or utility the meter serves |
| SEIL | SEIL reference number (optional) |
| Configuration File | Meter model and its configuration file (from [Meter Model Management](#26-meter-model-management)) |
| Meter Type | For example 1-Phase or 3-Phase |
| Gateway Serial No. | Gateway this meter is wired to, or **Unassigned** |
| Physical Location | Where the meter is installed |
| Meter Role | **Client Meter**, **Check Meter**, **CUSA** (common-use service area) or **Spare Meter** |
| Multiplier | CT/PT multiplier applied to the readings (default 1) |
| Use Meter ID as Address? | **YES**: the gateway polls the meter using its Meter ID. **NO**: it uses the *Alternate Address*. |
| Alternate Address | Modbus address to use when the field above is **NO** |
| Status | **Active** or **Inactive** |

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Save** | Creates the meter. |
| 2 | **Clear** | Empties all fields. |
| 3 | **Close** | Closes the form without saving. |

> After you add or change meters on a gateway, set that gateway's **Update CSV** toggle to **ON** ([2.2](#22-gateway-management)) so the gateway receives the new meter list.

#### Editing a meter — *Edit (pencil) icon*

![Edit meter form](images/32-meter-edit.png)

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Update** | Asks for confirmation, then saves the changes. |
| 2 | **Clear** | Empties the fields. |
| 3 | **Close** | Closes the form without saving. |

#### Meter Information — *View (eye) icon*

![Meter information](images/33-meter-view.png)

A read-only summary of the meter: gateway, configuration, location, role, and the SAP fields (company code, business entity, building, land, rental object, contract, measuring point and so on). **Close** dismisses it.

#### Offline Meters pop-up

![Offline meters](images/34-meter-offline.png)

The pop-up lists this site's meters that are not reporting, with their gateway, status, last reading date and how long they have been offline. **DOWNLOAD** saves the list as `Offline-meters.xlsx`. **Close** dismisses the pop-up.

---

### 2.4 Unassigned Meters

**Open it from:** the **[ Unassigned Meters ]** link on Meter Management.

The list shows meters that belong to the site but are not linked to any gateway, such as spare stock or meters waiting to be installed.

![Unassigned meters](images/35-meter-unassigned.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **[ ←Back ]** | Returns to the previous page. |
| 2 | **[ +Add ]** | Adds a meter. The **Gateway Serial No.** field defaults to *Unassigned*. |
| 3 | **[ Gateway List ]** | Opens Gateway Management for the site. |
| 4 | **[ Meter Management ]** | Returns to the site's assigned-meter list. |
| 5 | **[ Offline Meters ]** | Same as in 2.3. |
| — | **View / Edit / Delete** icons | Same as in 2.3. To assign a meter, click **Edit**, choose a gateway in **Gateway Serial No.**, and click **Update**. |

---

### 2.5 Gateway Upload

**Menu:** Maintenance → Gateway Upload *(Admin only)*

Use this screen to add many gateways at once from an Excel workbook. The upload has two steps: **Validate / Preview** checks the file and saves nothing, then **Import Gateways** saves the rows.

![Gateway upload](images/72-gateway-upload.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Destination site** | Site the new gateways will belong to. |
| 2 | **Excel workbook (.xlsx)** — *Choose File* | Selects the workbook (maximum 5 MiB). |
| 3 | **Validate / Preview** | Uploads the file in check-only mode and shows each row's result. **Nothing is saved.** |
| 4 | **Import Gateways** | Saves the eligible rows. Available only after a successful preview. |
| — | **View Site Gateways** | Opens Gateway Management for the destination site. |

**Workbook format.** Use a sheet named **Gateway** or **Asbuilt** (or a workbook with only one sheet). It needs a header row with these columns: `Gateway Serial No` (or `Gateway Serial #`), `MAC Address` (or `Gateway MAC Address`), `Gateway Location`, `IP Address` (or `Gateway IP Address`). The columns `IDF Number`, `Switch` and `Port Number` are optional.

**Preview results**

![Gateway upload preview](images/73-gateway-upload-preview.png)

Each row shows a **Status** (*Eligible (not saved)*, *Already exists*, *invalid*) and any **Warnings / Errors**, for example *"MAC address is already assigned to another gateway."* If any row is invalid, the import is blocked with *"Validation failed. No gateways were saved."* Correct the workbook and preview it again.

---

### 2.6 Meter Model Management

**Menu:** Maintenance → Meter Model Management *(Admin only)*

A *meter model* links a meter make/model to the configuration file the gateway uses to read it.

![Meter model list](images/40-model-list.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **[ ←Back ]** | Returns to the previous page. |
| 2 | **[ +Add ]** | Opens the empty **Meter Model Properties** form. |
| 3 | **Row radio button** | Opens the model's edit form. |

**Add form**

![Add meter model](images/41-model-add.png)

| Field / Button | Description |
|-------|-------------|
| Meter Model | Model name, for example `EM-3P-100` |
| Configuration File | Gateway configuration file name, for example `em3p100.cfg` |
| **Save** | Creates the model. |
| **Clear** | Empties the fields. |
| **X** (top-right) | Closes the form. |

**Edit form**

![Edit meter model](images/42-model-edit.png)

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Update** | Saves the changes. **Every meter that uses this model is updated automatically** with the new model name and configuration file. |
| 2 | **Delete** | Asks for confirmation, then deletes the model. |
| 3 | **Clear** | Empties the fields. |
| X | **Close** | Closes the form. |

---

### 2.7 Meter Upload

**Menu:** Maintenance → Meter Upload *(Admin only)*

Use this screen to add or update many meters at once from an as-built Excel workbook.

![Meter upload](images/70-meter-upload.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Destination site** | Site the meters belong to. |
| 2 | **Excel workbook (.xlsx)** — *Choose File* | Selects the workbook (maximum 5 MiB). |
| 3 | **Validate / Preview** | Checks the workbook and shows each row's result. **Nothing is saved.** |
| 4 | **Import Meters** | Saves the rows. Available only after a successful preview. |
| — | **View Site Meters** | Opens Meter Management for the destination site. |

**Workbook format.** Use a sheet named **Asbuilt** (or a workbook with only one sheet). For each gateway, add a row with `Gateway Serial No` and the serial number in the cell to its right. Under it, add a header row with `Meter Location`, `Meter Serial No`, `Meter Designation/Tenant`, `Meter Type`, `Config File`, `Modbus Address` and `Meter Multiplier`, then one row per meter. The sheet can repeat this block for several gateways.

**Preview results and overwriting existing meters**

![Meter upload preview](images/71-meter-upload-preview.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Overwrite the existing meters with the workbook values** (checkbox) | Appears only when some meter serial numbers already exist at the site. Each existing meter shows a **↳ Currently saved** row under the workbook row, with the differences highlighted. Tick the box to replace the saved values. Leave it unticked to keep the existing meters as they are and import only the new ones. |
| 2 | **Import Meters** | Saves the new meters, plus the overwritten ones if you ticked the box. |

Row statuses include *New (not saved yet)*, *Already exists* and *Invalid*. Warnings explain problems such as *"Config File has no matching meter model; model ID will be 0."* Add the missing model in [Meter Model Management](#26-meter-model-management) first if you want the model filled in.

> After an import, set **Update CSV** to **ON** for the affected gateways so they receive their new meter lists.

---

### 2.8 User Management

**Menu:** Maintenance → User Management *(Admin and OM)*

![User list](images/50-user-list.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **[ ←Back ]** | Returns to the previous page. |
| 2 | **[ +Add ]** | Opens the empty **User Properties** form. |
| 3 | **Row radio button** | Opens **User Access** to edit the user. |
| 4 | **Add Access** (＋ icon) | Opens the site-assignment window for this user (see below). |
| 5 | **View Access** (eye icon) | Shows the sites this user can access, and lets you remove them. |

#### Adding a user — *+Add*

![Add user](images/51-user-add.png)

| Field | Description |
|-------|-------------|
| Name | User's full name |
| Username | Login name |
| Password / Confirm Password | Initial password. Type it twice. |
| User Role | **Admin**, **Operations Analyst/Manager** (OM), **BAO/BAM** (BA) or **Resident Engineer** (RE). See [1.3](#13-user-roles-and-what-each-can-do). |

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Save** | Creates the user. |
| 2 | **Clear** | Empties the fields. |
| 3 | **Close** | Closes the form without saving. |

#### Editing a user — *row radio button*

![Edit user](images/52-user-edit.png)

| # | Button | What it does |
|---|--------|--------------|
| 1 | **Update** | Saves the name, username and role changes. |
| 2 | **Reset Password** | Asks for confirmation, then resets the user's password to the default **`123456`**. Tell the user to change it right away in **Account Settings**. |
| 3 | **Delete** | Asks for confirmation, then deletes the user. |
| 4 | **Close** | Closes the form without saving. |

#### Add Access (＋)

![Add access](images/53-user-add-access.png)

The window lists every site in two groups, **Mall** and **CPG**. Tick the sites the user may see. The header checkbox ticks or unticks every site in that group. **Save** stores the selection and **Close** discards it.

#### View Access (eye)

![View access](images/54-user-view-access.png)

The window lists the sites the user can access, with each access expiry date. Click the red **trash** icon in the *Action* column to remove access to that site. **Close** dismisses the window.

---

## 3. Reports menu

All report screens work the same way: choose the filters, click **Submit**, and the result appears below the form. Most reports have a **DOWNLOAD** button that saves the result as an Excel or CSV file. **[ ←Back ]** returns to the previous page.

> Reports are limited to the sites you can access. Date ranges are limited to 366 days. If the filters are incomplete or invalid, the report shows a message such as *"Choose valid report filters."*

### 3.1 Raw Data

**Menu:** Reports → Raw Data. Shows every reading logged by one meter over a date and time range.

![Raw data form](images/80-raw-form.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Select Site** | Choose the site code. The meter list then loads for that site. |
| 2 | **Meter** | Type or pick the meter ID. The suggestions come from the selected site. |
| 3 | **Date** | Click to open the date-range picker and choose the start and end date and time. |
| 4 | **Submit** | Runs the report. |

![Raw data result](images/81-raw-result.png)

The result header shows the customer, meter, site, gateway and date range. The table lists each reading: voltages (vrms_a/b/c), currents (irms_a/b/c), frequency, power factor, kW, kVA, kVAR, and the kWh and kVARh registers. **DOWNLOAD** saves it as `Meter-readings.xlsx`.

### 3.2 KW Demand

**Menu:** Reports → KW Demand. Charts a meter's demand (kW).

![KW demand form](images/82-kw-demand-form.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Select Site** | Choose the site code. |
| 2 | **Meter** | Choose the meter. |
| 3 | **Interval** | **15 Minute** or **Hourly** demand. |
| 4 | **Date** | Date range to chart. |
| 5 | **Chart Type** | **Column** (bars) or **Spline** (smooth line). |
| 6 | **Submit** | Draws the chart and the data table. |

![KW demand chart](images/82-kw-demand.png)

**Chart controls**

* Hover over a bar or point to see its exact value and time.
* The **☰ menu** at the top right of the chart can print the chart, download it as an image (PNG/JPEG/SVG) or PDF, or download the chart data.
* Click a series name in the legend to hide or show that series.
* **DOWNLOAD** (above the data table) saves the figures as Excel: `Meter-15-minute.xlsx` or `Meter-hourly-demand.xlsx`.

### 3.3 KWh Consumption

**Menu:** Reports → KWh Consumption. Charts a meter's energy use (kWh).

![KWh consumption form](images/84-kwh-consumption-form.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Select Site** | Choose the site code. |
| 2 | **Meter** | Choose the meter. |
| 3 | **Interval** | **Hourly** or **Daily** consumption. |
| 4 | **Date** | Date range to chart. |
| 5 | **Chart Type** | **Column** or **Spline**. |
| 6 | **Submit** | Draws the chart and the data table. |

![KWh consumption chart](images/84-kwh-consumption.png)

The chart controls are the same as in 3.2. **DOWNLOAD** saves the data as `Meter-hourly-consumption.xlsx` or `Meter-daily.xlsx`.

### 3.4 Location

**Menu:** Reports → Location. Shows the start reading, end reading and consumption of every meter in a site over a date range.

![Location report form](images/86-location-form.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Site** | Type or pick the site. The Building list then loads. |
| 2 | **Building** | **All**, or one building in the site. Choose a building if the report is too large. |
| 3 | **Date** | Start and end date of the period. |
| 4 | **Include only meters with Valid SAP Information?** | **No**: include every meter. **Yes**: include only meters with a measuring point, a valid rental-object date, a contract number and a tenant name. Hover over the label for the full rule. |
| 5 | **Meter Role** | **Client Meter**, **CUSA**, **Check Meter** or **Spare Meter**. |
| 6 | **Submit** | Runs the report. |

![Location report result](images/87-location-result.png)

The result lists each meter's measuring point, customer, meter ID, gateway, building, location, start and end readings, multiplier and kWh, with the total kWh at the top and bottom. **DOWNLOAD** saves the report as Excel.

### 3.5 SAP

**Menu:** Reports → SAP. Produces the monthly meter-reading file for upload to SAP billing.

![SAP report form](images/88-sap-form.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Site** | Type or pick the site. |
| 2 | **Building** | **All** or one building. |
| 3 | **Month** | Any date in the billing month. The site's **Cut Off** day ([2.1](#21-site-management)) decides the reading date. |
| 4 | **Meter Role** | Client Meter / CUSA / Check Meter / Spare Meter. |
| 5 | **Version** | **New (Comma Delimited)** produces `SAP-report.csv`. **Old (Space Delimited)** produces the legacy fixed-width `SAP-legacy.txt` format. |
| 6 | **Submit** | Runs the report. Use **DOWNLOAD** to save the file. |

![SAP report result](images/89-sap-result.png)

*"No Result Found"* means no meter matched the filters for that month. This can happen when meters lack SAP measuring-point data or there are no readings at the cut-off.

### 3.6 Meter List

**Menu:** Reports → Meter List. Lists the meter master data.

![Meter list form](images/90-meterlist-form.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Site** | Type or pick the site. |
| 2 | **List Type** | **Location**: meters grouped by physical location and gateway. **SAP**: the SAP master-list format. |
| 3 | **Submit** | Runs the report. |

![Meter list result](images/91-meterlist-result.png)

**DOWNLOAD** saves the list as `Meter-list.xlsx` (Location) or `Meter-master.xlsx` (SAP).

### 3.7 As Built Plan

**Menu:** Reports → As Built Plan. Documents what is installed at a site: the site network settings, then each gateway (serial, MAC, IP, location, IDF/port) with the meters connected to it.

![As built plan form](images/92-abp-form.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Site** | Type or pick the site. |
| 2 | **Submit** | Runs the report. |

![As built plan result](images/93-abp-result.png)

**DOWNLOAD** saves the plan as `as_built_meter_list.xlsx`. The download uses the same layout as the [Meter Upload](#27-meter-upload) workbook, so you can edit it and upload it again.

---

## 4. Account menu

### 4.1 Account Settings

**Menu:** Hi *username*! ⚙ → Account Settings

![Account settings](images/60-account-settings.png)

| Field / Button | Description |
|-------|-------------|
| NAME / USERNAME | Your display name and login name. You can edit both. |
| OLD PASSWORD | Your current password, required to confirm any change. |
| NEW PASSWORD / CONFIRM PASSWORD | Your new password, typed twice. |
| **① Submit** | Saves your changes. |

### 4.2 Logout

**Menu:** Hi *username*! ⚙ → Logout. Ends your session and returns to the login page. **Always log out when you finish.** An account can be logged in from only one place at a time, so a session left open can block your next login from another computer.

---

## 5. Status indicators and messages

| Indicator | Meaning |
|-----------|---------|
| **ONLINE** (green) | Site or gateway sent data in the last 24 hours. Hover to see the last update time. |
| **OFFLINE** (red) | No data for more than 24 hours. Use **Offline Gateway** / **Offline Meters** to see how long. |
| **No Data** (black) | Gateway has no meters connected, or is a spare. |
| **ON** (green) / **OFF** (red) | Gateway update flags (Update CSV, Update Location, Remote SSH, Force LP). Click to switch. |
| Yellow box on an upload | Warning that needs a decision, for example overwriting existing meters. |
| Red box on an upload | Validation failed. Nothing was saved. |

---

## 6. Troubleshooting / FAQ

**I can't log in: "This account is already logged in."**
Log out from the other browser or computer. If that is not possible, wait for the session to expire, or ask an administrator.

**A menu item I need is missing.**
Menus depend on your role ([1.3](#13-user-roles-and-what-each-can-do)). Ask an Admin to change your role.

**A site is missing from my lists and reports.**
Ask an Admin or OM to grant you access to the site with **Add Access** in [User Management](#28-user-management).

**I added meters but the gateway is not reading them.**
Check that each meter is assigned to the right gateway and is **Active**. Then set the gateway's **Update CSV** toggle to **ON**. The flag returns to **OFF** once the gateway has downloaded the new list.

**A gateway shows OFFLINE.**
Click its IP address to check whether it is reachable. Check the power and network connection on site. Once data resumes, the status changes back to ONLINE.

**My report says "Choose valid report filters" or "The report is too large."**
Make sure you picked a site, a meter (where needed) and a valid date range of no more than 366 days. For large sites, choose one **Building** instead of *All*.

**The upload preview says "Unable to read the XLSX workbook."**
Save the file from Excel as a normal **Excel Workbook (*.xlsx)**, not .xls or .csv, and check that the sheet and column names match sections [2.5](#25-gateway-upload) and [2.7](#27-meter-upload).

---

## 7. Load Profile portal

The **Load Profile portal** (web_lpV2) is a separate web application that runs alongside the AMR portal. Meters that record a load profile store their readings at fixed intervals (for example every 15 minutes), and the gateways upload these readings to the server as files. The portal lets you:

* see which meters are still sending load-profile data (**Load Profile Status**),
* browse, preview and download the raw files each meter uploaded (**Load Profile**), and
* build a report of the stored interval readings for one meter and date range, and download it as CSV (**Load Profile Logs**).

The Load Profile portal is **read-only**. Sites, meters, gateways and users are set up in the AMR portal ([section 2](#2-maintenance-menu)), and the Load Profile portal reads the same data. Only meters marked for load profile in their meter details appear in it.

> **About the screenshots.** The screenshots in this section come from a test copy of the Load Profile portal that uses the same made-up demo sites and meters as the rest of this manual.

### 7.1 Logging in and navigation

Open the Load Profile portal's address in a browser (normally a separate path such as `https://<your-server>/lp/`). Log in with the **same username and password you use for the AMR portal**.

![Load Profile login page](images/lp-01-login.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Username** | Your AMR portal username. |
| 2 | **Password** | Your AMR portal password. |
| 3 | **Login** | Logs in and opens **Load Profile Status**. |

As in the AMR portal, an account can only be logged in to the Load Profile portal from one browser at a time (see [1.1](#11-logging-in)).

**Who sees what.** Admin users, and users whose access is set to *All*, see every site. Other users see only the sites assigned to them with **Add Access** in AMR [User Management](#28-user-management), as long as that access has not expired.

![Load Profile navigation bar](images/lp-02-landing.png)

| # | Menu | What it does |
|---|------|--------------|
| 1 | **Load Profile** | Opens [7.3](#73-load-profile-file-list-and-viewer), the list of files each meter uploaded. |
| 2 | **Report ▾** | Opens the report menu (below). |
| 3 | **Hi *username*! ⚙** | Opens the account menu, which contains **Logout**. The Load Profile portal has no Account Settings page. Change your password in the AMR portal ([4.1](#41-account-settings)). |

![Report menu](images/lp-03-menu-report.png)

| Menu item | Goes to |
|-----------|---------|
| Load Profile Logs | [7.4](#74-load-profile-logs-report): interval readings for one meter, with CSV download |
| Load Profile Status | [7.2](#72-load-profile-status): the last load-profile reading of every meter at a site |

![Account menu](images/lp-04-menu-user.png)

### 7.2 Load Profile Status

**Menu:** Report → Load Profile Status. This page also opens right after you log in.

Use this page to spot meters that have stopped sending load-profile data.

![Load Profile Status](images/lp-10-status.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Select Site** | Choose a site (shown as *code \| name*). The table loads as soon as you choose. |

**Columns**

| Column | Meaning |
|--------|---------|
| Meter ID | Meter serial number |
| Client | Tenant or customer the meter serves |
| Location | Site code |
| Date | Date and time of the **latest** load-profile reading stored for the meter. **NO DATA FOUND** means the server has no load-profile reading from that meter. |

The table is sorted by **Date, oldest first**, so meters with no data or the oldest last reading are at the top. Any meter whose date is well behind today is not uploading. Check its gateway in AMR [Gateway Management](#22-gateway-management).

### 7.3 Load Profile (file list and viewer)

**Menu:** Load Profile

Each time a gateway uploads a meter's load profile, the server keeps the file. This page lists those files, shows their contents, and lets you download them.

![Load Profile file list and viewer](images/lp-20-files.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Select Site** | Choose the site. The meter field then loads that site's load-profile meters. |
| 2 | **Meter** (Company/Meter ID) | Type or pick the meter ID. The suggestions show *tenant – meter ID*. The file list loads when you pick a meter. |
| 3 | **Page** | The file list shows 10 files per page, newest first. Type or step to another page number to see older files. |
| 4 | **File name** (button) | Shows the file's contents in the **Log** panel on the right. |
| 5 | **Download** | Downloads that file as a text file, exactly as the gateway sent it. |
| 6 | **Log** panel | Shows the selected file. The preview stops after **1,000 lines**. Use **Download** to get the whole file. |

Under the list, **Total Files** and **Total Pages** show how many files the meter has. File names follow the pattern `METER_lp1_YYYY-MM-DD.txt`, so the date in the name tells you which day's upload it is.

Page 2 of the same meter:

![File list page 2](images/lp-21-files-page2.png)

### 7.4 Load Profile Logs report

**Menu:** Report → Load Profile Logs

The report shows the interval readings stored in the database for one meter and time range. You can view them on screen or download them as CSV.

![Load Profile Logs filters](images/lp-30-report-form.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Date Start** | Start of the range, as `YYYY-MM-DD HH:MM:SS`. Click the field to open a calendar (below). The default is **yesterday 00:05:00**. |
| 2 | **Date End** | End of the range, in the same format. The default is **today 00:00:00**. |
| 3 | **Sort Date** | **Ascending** (oldest first) or **Descending** (newest first). |
| 4 | **Select Site** | Choose the site. The meter field then loads that site's load-profile meters. |
| 5 | **Meter** (Company/Meter ID) | Type or pick the meter. |
| 6 | **Submit** | Runs the report. |

**Date picker.** Click **Date Start** or **Date End** to open the calendar. Use **‹ ›** to change month, click a day, and use the **clock** icon to set the time. The **✕** icon closes the calendar.

![Date picker](images/lp-33-datepicker.png)

**Result**

![Load Profile Logs result](images/lp-31-report-result.png)

| # | Control | What it does |
|---|---------|--------------|
| 1 | **DOWNLOAD** | Downloads the same rows as `load-profile.csv`, which opens in Excel. |

The heading shows the meter's tenant name. Each row is one interval:

| Column | Meaning |
|--------|---------|
| DateTime | Date and time of the interval reading |
| Event ID | Event or status code the meter recorded for the interval, as sent by the gateway |
| CH1 … CH20 | Channel values. Which quantity each channel holds depends on the meter's configuration. In the demo, CH1 = kW and CH2 = kWh delivered. **All values are already multiplied by the meter's Multiplier** ([2.3](#23-meter-management-per-site)). |

A few sites use their own column layout: for example a billing layout of *SEIL, BDATE, TIME, KW_DEL, KWH_DEL, KVARH_DEL, KW_REC, KWH_REC, KVARH_REC*, or a power-quality layout of *Date, Phase, Amplitude(%), Duration, sag/swell, Ave. Amplitude(%)*. The download uses the same columns as the screen.

**Limits.** A report can hold at most **10,000 rows**, which is about 104 days of 15-minute data. For a longer period, run several shorter reports. *No Result Found* means the meter has no stored readings in that range.

### 7.5 Using the report on a phone

On a phone-sized screen, the Load Profile Logs filters are hidden so the results have room. A **brown quarter-circle button** in the bottom-left corner shows or hides the filter panel.

| Filters hidden | Filters shown |
|:-:|:-:|
| ![Phone view, filters hidden](images/lp-34-mobile-closed.png) | ![Phone view, filters shown](images/lp-35-mobile-open.png) |

| # | Control | What it does |
|---|---------|--------------|
| 1 | **Corner button** | Tap to show the filter panel, then fill it in and tap **Submit**. Tap the button again to hide the panel. If the first tap seems to do nothing, tap once more. |

On a phone, the navigation menus are behind the **☰** button at the top right.

### 7.6 Logout

**Menu:** Hi *username*! ⚙ → Logout. Ends your Load Profile portal session. Always log out when you finish, so the single-login lock does not block your next login.

### 7.7 Load Profile troubleshooting

**A meter is missing from the meter list.**
Only meters enabled for load profile appear. Check that the meter belongs to the selected site and has load profile enabled in its meter details in the AMR portal. Also check that you have access to that site.

**"Site access denied" or "Meter access denied".**
You do not have access to that site, or your access has expired. Ask an Admin or OM to add it in AMR [User Management](#28-user-management).

**"Meter is unavailable or ambiguous; select its site."**
Select the site first, then the meter.

**"Use a valid date range and ASC or DESC order."**
Dates must be in the form `YYYY-MM-DD HH:MM:SS`, for example `2026-11-28 00:00:00`, and the start must not be after the end.

**"Report exceeds 10000 rows; select a smaller date range."**
Shorten the date range ([7.4](#74-load-profile-logs-report)).

**A meter's file list is empty, but Status shows recent data (or the reverse).**
The file list shows files the gateway uploaded, while Status and Logs show readings stored in the database. A short gap between the two is normal while new uploads are imported. If the gap lasts, report it to your administrator.
