# Changelog

All notable changes to HR Manager will be documented in this file.

## [1.1.2] - 2026-12-28 - Year in Review: Notice Board

**Compatibility: backwards compatible.** Four migrations: 000078 for leave, 000079 to 000081 for the info board and the recruiter board, with tables of their own, tick boxes on webhooks and two indexes. They change nothing you have, and leave that is set today stays as it is. Earlier years on Corp Year can go up once, see *Years that stay*. Six entries in the menu are tabs of two now, and their old addresses still open them. Give somebody the new *Handle leave requests* permission, and tick *Leave requests*, *Info board* and *Recruiter board* on a webhook if you want those in Discord. If you require a scope profile under Settings → SSO & Scopes, members see from this version on which of its scopes their keys are missing, so check that it only holds what you really need.

### Info board

- **News for members, on a tab of its own on My Corp.** Posts have a title, a date and the name of whoever wrote them, newest first. The tab comes with the first post, so nobody gets an empty one.
- **Members see what is new to them**: a count on the tab, a line on Overview, and a mark on the post until they have had the board open. Somebody with characters in two corporations hears about the other one as well. A post nobody opened stops counting as new after 30 days, so whoever joins later does not start with a pile of old news.
- **Posts are on the board only.** Tick *Show it on Overview too* and the whole post is on Overview as well, under the message from HR, until its last day has passed or you take the mark off.
- **Pin a post** and it stays at the top of the board. **Give it a last day** and members no longer see it after that, in EVE time. You still have it, so you can change it or give it another day.
- **A post can be for some squads only.** Tick them under *Only for these squads*, and only people who are in one of them see the post, for example your directors. For everybody else it isn't there: not on the board, not on Overview, not in the count. A badge on the post says which squads it is for.
- **Squads never open it to another corporation.** A post belongs to the one you wrote it for, so whoever is in the same squad but has no character there doesn't see it.
- **A post for squads is never sent to Discord**, because everybody in the channel could read it. If its squads are deleted in SeAT nobody sees it any more, rather than everybody, and your list and Diagnostics say so. Hidden squads are only named to the people in them, and SeAT's new hidden automatic squads to no reader at all.
- **HR Manager → Member Content → Info Board** is where you write, for one corporation at a time. Correct a post later and members read when it was changed.
- **New permission, *Write on the info board*** (`hr-manager.board`), for somebody who should post news and nothing else. Directors and admins can write without it. Everybody only writes for corporations they have a character in, admins for all.
- **New webhook category, *Info board***: the title, the first lines and a link. Off until you tick it, and each post has a box *Also tell Discord* on top of that. It goes out once and mentions the role on the webhook. A correction sends nothing.
- **The message from HR stays** as it is, at the top of Overview. It is for what always counts, the board for what is new.

### Recruiter board

- **News for the people who recruit, at the top of the HR Dashboard**: what to look for right now, how to answer applicants, who to ask. Everybody with the *Recruiter* permission reads the posts of the corporations they belong to. Members never see them.
- **It works like the info board**: pin a post, give it a last day, correct it later. The Dashboard shows the first three in full and folds the rest.
- **HR Manager → Recruitment Pages & Info → Recruiter Board** is where you write. Directors and admins can, and so can anybody with the new permission *Write on the recruiter board* (`hr-manager.recruiter_board`), for a head recruiter who is not a director.
- **New webhook category, *Recruiter board***, apart from *Info board*, so nothing for recruiters ends up in the members' channel. Off until you tick it, and each post has the box *Also tell Discord*.

### Dashboard

- **Joined and left**: how many came and went in the last 12 months, month by month, by character or by player. A player joins with their first character and leaves with their last, so alts change nothing there. With several corporations you pick one, and for a corporation HR hasn't followed for that long it says since when.
- **My stats**: what became of the people you got in, as main handler or counting the ones you helped with as well. How many are still here, how many left again, how many never joined, and how many percent of those who joined stayed. Somebody stays as long as one of their characters does.
- **It covers what HR already has on record**, and nothing new is stored for either. Both have the figures as a table underneath.

### Text editor

- **Buttons for bold, italic, headings, lists, quotes, links and a line** above the text on both boards and the message from HR, like the ones recruitment pages have. Pressed again, a button takes off what it put on, and Ctrl+Z takes back the last one. A list or a heading works on whole lines, wherever the cursor is. That goes for recruitment pages as well.
- **Preview** shows the text the way it will be read, before you save it.
- **A new line stays a new line in the message from HR too.** It took an empty line between two lines before. This also shows in the message you have now.

### Who handles an application

- **Whoever joins first is its main handler**, and everybody after that helps. The applications list has a column for each, the Dashboard names the main handler, and the application itself marks who is which. When the main handler leaves, the one who joined next takes over.
- **Handled by me on the Dashboard**: the open applications you are on, the longest waiting first, and the last ten that are decided, with how many there were and how many of those were yours as main handler. It has every application you took part in, as main handler or not.
- **Handled by me on the applications list** does the same for all of them, together with a status and the search.
- **Top recruiters under Corp Health counts an application for its main handler.** It went to whoever pressed the last button, which was often a director. With nobody on the handler list it still does. The figure is worked out for the last 90 days when you open the page, so those are counted this way from the update on. Nothing stored changes.
- **Joining twice no longer costs you your place.** Pressing *Join as handler* again, from a page that was still open, set the date you joined to that day and emptied your role label. Whoever did that before this update has their place back as well.

### Menu

- **Three entries with tabs instead of seven.** *Member Requests* has Alt Invites, Leave Requests and Reports, each with how many wait, and opens on the first one where something does. *Member Content* has the message from HR with the squads, the info board and surveys: everything you fill for My Corp. *Recruitment Pages* is *Recruitment Pages & Info* now, with a third tab for the recruiter board.
- **Everybody only gets the tabs they have a permission for**, and no entry without any. Permissions are as they were, and old links and bookmarks still open their page.

### Leave of absence

- **Members ask for leave on My Corp**, on a tab of its own: a first and a last day, and a reason if they want to give one. They see there what became of it, and Overview tells them about an answer and how long their leave still runs. Up to a year ahead and a year long, never two on the same day.
- **HR Manager → Member Requests → Leave Requests** is where it is answered, with a message to the member if you like. It has a permission of its own, *Handle leave requests* (`hr-manager.leave`), which no other brings, not even Director, and which opens no player pages. Admins have it. Nobody answers their own request. The dashboard counts what waits.
- **It begins and ends by itself**, in EVE time, with a new hourly command `hr-manager:leaves`. The last day still counts. Three days before the end My Corp asks whether they need longer, and somebody who is back early says so with one button. HR can end leave or take it back.
- **The reason stays between the member and the people who answer.** It is in no Discord message and on no player page.
- **A purge comes first.** A request can't be approved while the player is marked for purge, and leave that was approved waits until a director cancels it.
- **New webhook category, *Leave requests***: who asks for which days, who answered, and when leave begins and ends. Off until you tick it, and only a new request mentions the role. Webhooks with *Player Marked on LOA* or *Player Status Cleared* hear when leave begins or ends too. One that has several of them ticked gets one message.
- **Leave a director sets on a player page ends by itself as well**, unless the last day is left empty, and the member sees on My Corp how long it runs, without the reason.
- **Inactivity counts from the day somebody is back.** A long leave looked like months of silence to Corp Health the night after it ended, so whoever had just come back could be called dead weight. A wallet that stopped paying in is counted the same way.
- **The LOA badge goes once the last day has passed.** On the Players list and the player page it stayed until somebody cleared the status, though Corp Health had stopped going by it.
- The history timeline has an entry for when leave ends, next to the one for when it begins. Leave that was asked for is written down under whoever approved it.

### Search by name

- **Every field that takes characters, corporations or alliances can be searched by name.** Three letters of a name are enough, or the ticker, and picking somebody puts them in. On a list each one gets a line of its own.
- **Where**: *Never flag*, the standings list and the alliance-tax exempt members under Settings, the add forms for the blacklist, the whitelist and intel, blacklist proposals, the two lists of corporations and alliances on a recruitment page, and moving a character or merging two identities on a player page.
- **Part of a name finds whoever SeAT has come across.** EVE itself only answers for whole names, so for anybody else type the full one and choose *Look up in EVE*. Typing alone asks EVE nothing.
- **A corporation and an alliance with the same name are told apart.** Pick one of the two and its ID goes in instead of the name, so it is the one you picked that counts. *Never flag* keeps both when both are on it, where saving it again used to leave only one.
- **Names now work where only IDs did**: the alliance-tax exempt members, both lists on a recruitment page, and the identity to merge from. What you had there is kept, and shown by name. A name nobody can be found for is no longer dropped without a word.
- Typing and pasting names or IDs works as before.

### Players without a key

- **Somebody whose keys are gone stays on the Players list** until they really leave the corporation. The list only knew people with a working key on a character in the corp, so a player who took back the last one disappeared from it, while the Members page and the purge board still had them.
- **The list says so**: *No working key*, or how many are lost when some still work.
- **Whether they are still in the corp needs no key.** HR goes by the corporation's member list, SeAT's affiliations and EVE's public record, as it already did for departures and purges. Once they leave they go from the list, their purge closes and Former Members has them.
- **Lost characters count** under *Alts* and *In corp* on the list, as they do on the player page. Somebody who has just joined shows up as soon as the member list names them.
- **Corp Health → Access has them as one person**, with the in-game, SeAT and Discord roles they still have. Each lost character was a row of its own there, as one with no SeAT account and no access, so a Director who took their key back was no longer named as one. *Unregistered* only counts characters that are on no SeAT account now, and *with lost keys* filters for the others.
- **The recruitment access map names them too** when they hold an in-game or HR role.

### Security issues

- **Corp Health → Security** shows how often something happens that you should know about, month by month for the last 12 months: keys lost, joining without an application, blacklist hits, ISK with entities you rate badly, forbidden ships on contract, and payments the corporation doesn't usually make. Under it are the 10 people it happened with most, with what it was and when last, and the latest ones by date. Whoever has left since stays in it, marked *Left*. Directors only, like the rest of Corp Health.
- **It counts people, not records.** What the same person does of the same kind within 24 hours is one issue, so somebody who takes back the keys of ten characters is one, not ten.
- **Choose what counts.** Every kind has a button that counts it or leaves it out, for the figures, the chart and the list of people. ISK with people outside your alliance starts left out, because it is mostly ordinary trade, and so does joining without a SeAT account, because without one HR can't tell which characters belong to the same person. How many there are is on the button either way.
- **The player page has the same for one person**, over all their characters and as far back as HR goes: how many, a chart of the last 12 months, and every one with its date. A lost key that is back says *Given back*.
- **It covers what HR already has on record**, and nothing new is stored for it. For the months before HR kept track of a corporation, the page says so.

### ISK transfer flags

- **ISK between two characters of the same player is never flagged**, whether they are in your alliance or not. Some were: HR writes down who a character belongs to when somebody opens it, and next to one it had not written down yet it looked like somebody else. It goes by the SeAT account now, also when the key is gone. Only a character a director moved to another player counts as that player's.
- **The same goes for a corporation they run themselves**: one whose CEO is a character of the same player, as far as SeAT knows it. ISK with any other corporation counts as before, also when they have a character in it.
- **The ones flagged by mistake are gone** from the player page, the Security tab, the figures in Settings and the Discord message. Nothing is deleted: if the character turns out to be somebody else's, or the corporation gets another CEO, they are back.
- Ship contracts, blacklist proposals and the activity figures on Corp Health tell a player's characters apart the same way.

### Player page

- **Notes and history stay when a key goes.** What was written about one character, or about its application, was missing from the player page once that character's key was gone. It was never deleted, and is back.
- **A status you set shows at once.** Mark somebody on LOA or for purge, or clear it, and the page could go on showing the old status, without the button to undo it: a few minutes normally, up to 12 hours with *Pre-warm player profiles in the background* on. It was saved right away, only the page was behind.

### Corp Health

- **Nobody stays on file as dead weight in a corporation they left.** Leaving has always taken somebody off, with a working key or without. But the nightly run only goes through corporations somebody has a working key in, so once the last one was gone, whoever was still on file there stayed. They were on no page any more, only in the table. The run clears them now. Somebody SeAT can't place stays until it can.
- **The page starts like the other ones**, with what it does in a box and the corporation under it. With only one corporation its name is there instead of a dropdown.
- **The dropdown lists the corporations HR looks after**, like the one on Corp Year. Admins had every corporation SeAT ever came across in it, hundreds on a normal install. Directors have their own, as before.
- The Access tab is easier to read on a phone. Every row was as tall as a column is wide on a desktop.

### My Corp

- **Members see which scopes a key is missing.** A key that worked but lacked scopes you require said *Working* on My Corp, and only HR knew better. Now it says how many are missing and names them, on the Characters tab, with a line on Overview and in the count on the tab. It goes by the same profile as the Members page and Corp Health. Characters outside the corp are left alone, and with no profile required nothing is said.
- **It says how to fix it, in the way that works.** While somebody is signed in, SeAT asks EVE for the scopes their main has, so with a main that is missing some, linking a character again brings back the same gap. The page then says to sign out and in again with the main first, has a button for it and brings them back. With all of them on the main, linking again is enough.
- If SeAT's own login asks for less than you require, the button and *Re-link a character* use the profile you require instead.

- **January shows the year that just ended.** Overview and *Your year* open on it until February, and so does Corp Year for directors. They opened on a new year with nothing in it yet. The new one is a click away.
- **A milestone says which day it is on.** From 1 January it said *6 years in the corp this year*, even when that day was in December.

### Years that stay

- **Somebody who leaves keeps their figures, and goes on from there when they come back.** HR keeps a finished month for good in its own tables, and nothing is deleted when somebody leaves. Five gaps in that are closed.
- **Away for months**: the last months before they left were worked out again on their return, from what SeAT still had by then. They only go up now, and never down.
- **Their last days**: what somebody did between the nightly count and leaving only came in once they were back. HR looks at them until those months are finished.
- **A corporation HR stops looking after** keeps its last three months. Members lost those from their year there.
- **People who left before HR began counting**, with 1.1.0, are counted once now, from what SeAT still has of them. Earlier years on Corp Year go up by what they ratted and mined, and a member's place in the corp for those years can shift with more people in it. Nobody's own figures change. The hourly run does them after the members, so a big server can take a few hours.
- **An account deleted in SeAT** still counts once on Corp Year. What that person ratted, and mined at refineries, was added a second time.

### Speed

- **Less to read for the Players list, Corp Health and the charts.** To know who has left a corporation, HR read every join and leave it ever had, and for the Security tab the ISK flags of all years. Both have an index of their own now, so a big corporation on a small server doesn't wait for rows nobody asked about.

### Updating

- **An update shows on every page right away.** SeAT keeps a prepared copy of each page and only makes a new one when the page's file is newer. Those files carry the date of the release, so a page somebody first opened between the release and your update went on showing the old version until the release after that. HR now drops the copies of its own pages whenever the migrations run, which SeAT Docker does on every start. Pages of SeAT and other plugins are left alone.

## [1.1.1] - 2026-12-28 - Year in Review: Small Fixes

**Compatibility: backwards compatible.** No migrations, and everything you picked in 1.1.0 is kept.

### Settings

- **My Corp lists only the corporations you set up.** It had three fields for every corporation SeAT has a member list for, so on a server that hosts a few alliances it went on for hundreds of fields. Now you add the ones that need something else than the defaults, and the ones you use HR for come first in the list to pick from.
- **Back to the defaults** on a corporation takes it off the page again.
- A corporation where you had changed something in 1.1.0 is listed with what you picked. The others keep going by the defaults, as they did.
- Help and the README list these choices, what each starts on and what else it can be.

### Reports

- **The link in a Discord message about a report always opens HR's own page.** If you handle reports and sent that one yourself, it took you to My Corp without a word. Now you land on the list of reports, with a line that says it is yours and somebody else handles it, and a link to your side of it.

## [1.1.0] - 2026-12-27 - Year in Review

**Compatibility: backwards compatible.** New tables, and new columns on the webhook and ISK transfer flag tables; nothing already recorded is changed. The migrations only go forward. My Corp needs the new `hr-manager.member` permission, so nobody sees it until you give that to a role. Directors can run surveys straight away; `hr-manager.surveys` is for handing that to somebody who is not one. Reports need `hr-manager.issues`, `hr-manager.technical` and `hr-manager.incidents`, and blacklist proposals `hr-manager.blacklist`, which nobody but admins has until you give them out. **Diagnostics now opens for SeAT admins only**, not for the HR admin permission.

### 🎭 Two Faces, evolved

- **Line members use HR Manager too now.** Until this version both of its faces were for the people who run a corp, one to bring people in and one to look after them. Those are one face now, and the other belongs to everybody in the corp: My Corp, surveys, reports and alt invites, all below.
- **The Two Faces box in Help, the README and the plugin's description say it that way**, and the tagline is *The new era of recruitment and corporation management*.
- **My Corp says what it is part of**, in one line at the bottom of its pages.
- The Two Faces box in Help can be read on SeAT's light skin. Its text was nearly as light as the page behind it.

### 🪪 My Corp: a page for every member

- **A page of their own for the people in the corp, not only the people running it.** My Corp sits in the sidebar for anybody with the new **Member** permission. It is separate from View because some servers hand View to people who are not members. It only ever shows somebody their own account; notes, flags, categories and intel never reach it.
- **Eight tabs**: Overview, Activity, Your year, History, Characters, Squads, Surveys and Reports. Overview says what is waiting for you, a survey you have not answered, an answer from HR on a report or an alt invite, or a character in the corp whose key stopped working, then the message from HR and your year so far. With characters in two corps it also says when a survey or an answer waits in the one you are not looking at. Characters, Surveys and Reports carry a count while something there needs you. Each tab reads only its own figures, and on a phone they all fit across the screen.
- **Your year in the corp.** Days in the corp, kills and final blows, losses, PvE ISK (bounties, ESS and missions) and what you mined. Best month for each, biggest kill, worst loss, the systems you ratted and mined in most, which alts joined that year, and the anniversary if there is one. Any year with figures can be picked, and held against another one month by month.
- **Where you stand.** Next to your kills, PvE ISK and mining for the year it says how you compare, like *Top 12% in the corp*. Only the upper half gets to read it, so nobody is told they are at the bottom. This year is measured against everybody in the corp who is in SeAT, a past year against whoever did something for the corp in it, and in a group of fewer than five it says nothing.
- **There is something hidden on My Corp.** I'm not saying what or where.
- **Activity.** The last six months of all your characters in the corp together: ratting, missions, ore, trade, industry, planets, kills and losses. Next to it is what the corp got from you, like its cut of your ratting and the mining tax you paid or still owe, and where you took part, like fleets you called, mining ops and hours in EVE and in voice. These are the figures the player page has, so a member and a director read the same.
- **Every character on its own.** Activity, Your year and History add all your characters up, and a table under the totals has each of them apart.
- **History.** All-time totals and the last 24 months of kills, losses, PvE ISK and mining, a chart each, best month marked. The same figures are there as a table.
- **A time line** of when your main and each alt joined and left, where they came from and where they went. It reads EVE's corporation history, so it goes back further than SeAT does. First kill in the corp, biggest kill and best months sit on it too.
- **Your characters**: which are in the corp and which still have a working key, with a button to link one again. For one outside the corp you can ask for an invite there.
- **A message from HR** on the Overview tab, in Markdown.
- **It is the same page for directors.** My Corp is for looking and reporting. The message and the squads are set under HR Manager → My Corp Page.
- **Each figure says how far back SeAT's data goes** for that member, so a short history is not read as a quiet one.

### 🧮 How the numbers are counted

- **Other plugins' figures come first, SeAT's own fill in the rest.** With Ratting Manager and Mining Manager installed, ratting and the value of ore on My Corp and Corp Year are theirs, so they match what people see there. Without them HR reads each character's own wallet and SeAT's mining ledger, so nothing else has to be installed. The page says whose figures it shows. The months need Ratting Manager 1.0.2 and Manager Core.
- **PvE ISK is what you got after the corp's cut**, and the note under it says what the corp got.
- **Kills and losses go by the corporation on the killmail.** A kill two of your characters were on counts once, and a kill on somebody in the same corporation is not a kill.
- **PvE ISK and mining go by the corporation the character was in that day**, read from corporation history, so ratting done before somebody joined never counts for you. An ESS payout that went the other way is not income.
- **Biggest kill and worst loss are the dearest hull**, never a pod. Hulls, and ore Mining Manager has no price for, are valued at SeAT's average prices, so those are estimates.
- **The corp's year** is kills, losses, ISK in and out of the corp wallet by type, PvE ISK, mining, and how many members were active each month. **People who aren't signed in to SeAT count too**: what they mined at refineries comes from SeAT's own records, and what they ratted from Ratting Manager, so the corp's ratting is the figure Ratting Manager has. Somebody who signs in later is not counted twice. Moves between your own wallet divisions are left out of the ISK in and out.
- **Nothing is summed when a page opens.** `hr-manager:member-stats` runs hourly and brings each account up to date once a day, working out the last three months again. A run stops starting new accounts after five minutes and the next one carries on, so on a large server the first day fills in gradually. `--user=` builds one account now.
- New tables `hr_manager_member_months`, `hr_manager_member_summaries` and `hr_manager_corp_months`.

### 🗄️ Old years stay

- **A month is finished once it is more than two months old, and is then kept for good.** At the prices of its time, and even if SeAT later loses the killmails or the journal it was made from. In 2028 everybody can still look up their 2026.
- **A new alt adds its own past and changes nothing else.** Kills it shared with the characters already there count once. An alt that was on an account of its own before brings that account's months along.
- **It stays small**: at most twelve rows a year for each member, and twelve for each corp.
- **After a break it catches up.** The months to work out again are counted from the last run, so SeAT being off for a while leaves no hole.
- `hr-manager:member-stats --full` looks at finished months again, after importing old killmails for example. It adds what is new and never lowers a figure.

### 📈 Corp Year, and one year against another

- **HR Manager → Corp Year**, for directors: ships killed and lost, ISK in and out of the wallet with what most of it was for, PvE ISK, mining and how many people were active, for any year from 2026 on and month by month. Nobody is named on it.
- **One year beside another**, there and under Your year on My Corp. A chart for each figure, how much it went up or down, and the same figures as a table.
- **Only months both years have in full are compared.** In June, this year's January to May is held against last year's January to May, so a year that is still running is not made to look bad.

### 📋 Surveys

- **Made under HR Manager → Surveys**, one corporation at a time, by directors and by anybody with the new **Surveys** permission. It works on its own, so somebody can run the corp's surveys without seeing applications or player profiles. The message from HR on My Corp stays with directors. An open survey shows first on My Corp with a button to answer, until the member has.
- **Year in Review is one click.** What you did this year, what to keep and what to change, your goals and whether you met them, a project you would lead, the focus for next year and your most memorable moment. Every question can be changed before it opens, or start blank.
- **Headings, tick any, pick one, 1 to 5, short and long answers.**
- **Anonymous or named, chosen per survey.** An anonymous answer is stored with no user, no character and no time, and who answered is kept in a separate table from what they said. While the survey is open HR keeps a scrambled link to each anonymous answer, so that it can delete the answers of anybody who leaves before it closes. Closing erases every link, and after that nobody can match the two, directors and admins included. Until then only somebody with full access to the server could, and the page tells members so. A database backup made while the survey was open still holds the links. An anonymous answer cannot be changed after it is sent. Named answers can be changed until the survey closes.
- **Only people still in the corp when it closes count.** Somebody who answers and then leaves has an opinion worth reading but no say in what the corp does next. On an anonymous survey their answers are deleted as it closes, and the results say how many went. On a named one they are kept in a list of their own under the results, with a link to the person's Former Members record, and in the CSV marked as not counted. One alt still in the corp is still in, and coming back before it closes counts again. Leaving after it has closed changes nothing.
- **Vote value, chosen per survey.** Everybody counts the same unless you say otherwise. *By characters* gives one vote for each character somebody has in the corp. *By contribution* takes what reached the corp from them in the last six months, divides it by their characters in the corp and compares it with the corp's average: 1 is average, 0.5 the lowest, 3 the most unless you set another. It goes by the corp's cut of their ratting (Ratting Manager), mining tax paid and mining ops joined (Mining Manager), and fleets called or planned (SeAT Broadcast). Each of those weighs the same, one that nobody has anything in is left out, and it can only be picked with a plugin that measures one of them.
- **Alts brought in for a survey add nothing.** In both weighted kinds an alt adds to somebody's vote only if it had been in the corp for 30 days when the survey opened. However long the survey stays open, nobody grows into a louder voice. Mains always count, also on their first day. HR admins set the days for each corporation under Settings → My Corp, from 0 to 365, and a survey keeps the number it opened with. Members read the rule before they answer, and how many of their alts are too new.
- **An alt that leaves before the survey closes stops counting.** By characters nobody goes below one vote for it. After it has closed nothing changes any more.
- **New members are heard, and you can see who they are.** On a named survey anybody in the corp for less than 3 months when it opened has a *New member* badge in the results and a column in the CSV. When votes go by contribution they count as average at least, because they had no time to bring anything in yet. Somebody who comes back isn't new. Anonymous results never say it.
- **Results by votes show the people behind them.** Bars and percentages go by votes, with the number of people beside each. A named survey lists what every answer counts for, in the CSV too. Members read how votes count and what theirs counts for before they answer, and it is settled when the survey closes.
- **An anonymous survey by votes** shows that result only once it has closed, in whole percent, and stores no vote value with an answer. In a small corp somebody whose vote counts for much more than the others can still be recognised by it, and members are told so before they answer.
- **Results are live while a survey is open**, and the page refreshes itself every minute. A named survey shows everything. An anonymous one shows its counts and averages; the written answers and the CSV wait until it has closed, so nobody reads the words of somebody who then leaves. Somebody watching closely could still work out what one person ticked, by looking before and after they answer, or before and after the survey closes. Members are told what is visible when before they answer.
- **It opens by itself.** Set an open date, save, and the survey is scheduled: it opens on the minute, and the editor says so at the top. Without a date it stays a draft until you press **Open now**, which also opens a scheduled one early. A date that has already passed never opens a survey on a save, and the editor says why a draft is not going to open. Members cannot see it before then, not even by guessing its address. Until it opens, everything about it can still change.
- **Once it opens it is locked.** Only the close date can still move, and whether members see how it came out. To put a mistake right, copy it as a new draft with one click, close the open one and delete it.
- **An open survey cannot be deleted; close it first.** A closed one goes with every answer to it, after a warning that says how many and has the CSV download next to the delete button. Once a survey has answers, only a director or an admin can delete it; the Surveys permission is enough for a draft or one nobody answered.
- **What happened is on the survey**: who made it, what they changed, when it was set to open, opened, moved, closed or downloaded, and by whom. Never who answered.
- **A member's own year above the questions**, with where they stand in the corp, and beside it the corp's.
- **You choose what members see of the corp's year**, for each corporation, under Settings → My Corp: *Nothing*, *Kills and losses only* or *Everything*, with the corp wallet, PvE ISK and mining. It starts on kills and losses, which zKillboard shows anyway, so no corp puts its ISK in front of its members without having decided to. It counts for old surveys too. Somebody who runs surveys without being a director sees what the members do. Directors see all of it on the results, with a line that says how much of it members get.
- **The corp's figures are frozen when the survey closes**, so the results page shows them as they stood then.
- **The CSV is one click from the list**, and at the top of the results.
- **Results**: turnout against everybody in the corp with a SeAT account, as it was when the survey closed, a bar per choice, rating averages, every written answer, and a CSV download. You can let members see the tick-box counts once it closes.
- **`hr-manager:surveys`** runs every 10 minutes to announce surveys whose open date has come and close the ones past their close date.
- **Members get a reminder before it closes**, a day ahead, or in the last quarter of a survey that is open for less than four days. Move the close date and they get one for the new date.
- **Two webhook categories**, *Survey opened* for a channel members read, which gets the reminder too, and *Survey closed* for directors. Both off until you bind them.
- New tables `hr_manager_surveys`, `hr_manager_survey_questions`, `hr_manager_survey_responses` and `hr_manager_survey_participants`; two columns on `hr_manager_webhook_configurations`.

### ➕ Alt invites

- **A member can ask for one of their own alts to be invited**, from the Characters tab on My Corp, with a note if there is something HR should know. It has to be on their account with a working key and outside the corp, and there can be one request open for a character at a time.
- **HR Manager → Alt Invites** lists them for recruiters, personnel, directors and admins, whoever has waited longest first, apart from applications. Each says whose alt it is, which corp it is in now and whether its key works. It warns when anybody on that account is on the blacklist, and when nobody on it is in the corp any more.
- **Send the invite in EVE, then mark it here**, and My Corp tells the member to accept it. Or decline, with a reason if you want to give one. A no can still be turned into an invite. An invite that was sent can no longer be declined, and the list says who sent it and when.
- **It closes by itself** once SeAT shows the character in the corp. Nobody has to tick it off. The closed request says when the alt joined, to the minute as EVE has it.
- **An alt that joins without a request is flagged.** It is fine for it to be in, but nobody knows who let it in. If no invite was marked as sent and it has no accepted application of its own, *Member Joined* says **Alt joined without a request**, with what is known: nobody asked, somebody asked and nobody marked the invite, or HR had declined it. It then waits on Alt Invites, on the dashboard and under Corp Health → Membership until somebody presses *I invited it* or writes down who did. The first answer is kept, with the name of whoever gave it.
- **The message about any other alt says who sent the invite and when**, or who accepted its application.
- **Not every corp wants that.** Settings → My Corp has a switch for each corporation, on to start with. It only counts for joins from now on, and only in corps you run HR for, so not in one where members park their alts.
- **An alt still sets off no security alarm**: a character on an account that already has somebody in the corp never counted as joined without an application, and still does not.
- **One webhook category**, *Alt invites*, off until you bind it. It says who asks for which alt, and then who sent the invite or declined it, so two recruiters do not work on the same one, and when the member no longer wants it. Ten requests a day per member. The dashboard counts what is waiting and Diagnostics warns when one is over a week old.
- New table `hr_manager_alt_requests`; one column on `hr_manager_webhook_configurations`.

### 👥 Squads

- **Members see the squads worth joining, and join from My Corp.** Directors choose them under HR Manager → My Corp Page, each with a short explanation if they want one. The Squads tab shows once a squad is picked.
- **One click to apply.** A line for the moderators is filled in already and can be changed first. A squad without moderators lets people in straight away, as it does in SeAT.
- **SeAT stays in charge.** The buttons post to SeAT's own squad pages, so its rules, its moderators and the roles a squad gives work as they always did. HR Manager only keeps which squads to show and why.
- **Each squad says where the member stands**: in, applied and since when, can join, or none of their characters meets its rules. An application can be withdrawn there.
- **Manual squads only.** SeAT fills the automatic ones by itself, and hidden ones stay hidden. Diagnostics says when a picked squad has been removed or changed into one of those.
- New table `hr_manager_member_squads`.

### 📨 Reports from members

- **A member can tell HR something from My Corp** and gets the answer in the same place. Three kinds: an **issue**, something in the corp that is broken, missing or needs doing, a **technical issue**, help with setting something up such as SeAT, Discord, voice or the game, and an **HR incident**, how somebody behaved.
- **Each kind has a permission of its own**, *Handle issues*, *Handle technical issues* and *Handle incidents*. No other permission brings them, not even Director, because an incident can be about anybody. HR and SeAT admins have all three. For everybody else a report is not in the list, not in the count on the dashboard, and a 404 if they guess its number. Nobody handles a report they sent themselves.
- **Three ways to write on one**: to the member, as a note for everybody who handles that kind, or as a note only you see. The member never learns that there is a note.
- **Changing the status always takes a reason**, forward or back. The people who handle reports see it, the member sees the new status.
- **What happened is on the report**: when it was sent, added to and answered, and every change of status with who made it and why.
- **The Discord message about an incident says that there is one and nothing else**: not who sent it, not who it is about, not a word of it. The activity log keeps the number of a report and what was done with it, never its text.
- **Every report has the member's name on it**, and the form says so, along with who reads each kind. It also says that everybody who handles incidents can read one, so a report about one of them is better taken to the CEO.
- **HR Manager → Reports** lists them for the corporations you can see, the ones waiting for an answer first. The member sees the answer and the status on My Corp, and can add to it until it is closed. Admins can delete one.
- **Ten reports and thirty additions a day per member**, so nobody can flood the channel.
- **Three webhook categories**, *Issue reported*, *Technical issue reported* and *HR incident reported*, so technical ones can go to a channel of their own. They also say who answered, closed or reopened one, never what the answer or the reason was, and don't ping the role for that. All off until you bind them. Diagnostics says when nothing is bound to one of them, when no role has one of the permissions, and when a report has waited over a week.
- **The HR Manager menu opens for everybody who works with a page in it.** It needed Recruiter, so a director without it had the pages and no menu.
- New tables `hr_manager_reports`, `hr_manager_report_messages` and `hr_manager_timeline`, which also holds what happened to a survey; two columns on `hr_manager_webhook_configurations`.

### ✋ Blacklist proposals

- **A recruiter can propose somebody for the blacklist**, on a Proposals tab on the Watchlist: a main with the alts they know about, or a list of characters who have nothing to do with each other. It takes a reason, and suggests a severity and a corporation. A **Propose for the blacklist** button is on the blacklist, dossiers, intel pages and applications.
- **Nobody is on the blacklist until somebody approves it**, and that takes a permission of its own, *Approve blacklist proposals*. No tier brings it, not even Director, only admin. Nobody decides their own proposal.
- **Whoever decides picks who goes on it.** Every character has a tick box, says which corp it is in now, and whether it is on the blacklist or the whitelist. The other characters HR knows belong to the same player are listed under them, and the recruiter is not told their names. Severity, corporation, reason and expiry can all be changed first.
- **Declining takes a reason**, and the recruiter reads it. They see their own proposals and what became of them, never those of others, and the HR dashboard has a line when one was decided.
- **Somebody already on the blacklist or already proposed is left out**, and the recruiter is told who.
- **An application says when somebody on the account is proposed** and nobody has decided yet. It names the character and nothing else, and does not block accepting them.
- **One webhook category**, *Blacklist proposals*, off until you tick it: who proposes which characters, and who approved, declined or withdrew it. The reason is only on the page.
- The Activity Log says that something was proposed or declined, and names characters once they are on the blacklist.
- New table `hr_manager_blacklist_proposals`; one column on `hr_manager_webhook_configurations`.

### 📁 Former Members

- **A corp picker, and the page opens on the corps you use HR for.** HR keeps a record of leavers from every corp SeAT has a member list for, and the page lists the 500 who left last, so one big corp could fill it and push your own leavers off the end. A corp counts as one you use HR for when it has a recruitment page, a webhook, or somebody put on leave or up for purge in it. Every other corp with records is in the picker, and so is *All corps*. With none of those set up, it opens on all of them as before. Directors are only offered the corps they can see.
- **It says when the list was cut at 500**, and a search that finds nobody offers to search all corps.
- **Back to Former Members** on a record returns to the corp and search you came from.
- **Wallet contributed counts only what went to the corp.** It added up every donation the character made, to other players too, so somebody who moved ISK to their own alt looked like a big contributor. This goes for people who leave from now on; records already taken stay as they are.
- **What they mined is on the record without Mining Manager too**, from SeAT's own ledger.
- **People show by name, not by character ID.** Somebody who deletes their character leaves the corp for Doomheim, and EVE's character page stops naming them, so their record was taken without a name. HR now asks EVE's names service, which still knows deleted characters. Records already taken without a name show one too; the record itself is not changed.
- **Search finds them by name** as well.
- **The corps people were in and went to** show by name when SeAT has never seen that corp.
- **`hr-manager:backfill-member-archives` finds names the same way.** It only looked in SeAT's own character list.
- The zKillboard name lookup is gone. Its answer no longer carries names, so it never found one.

### 💸 ISK transfer flags

Donation flags, with more to them. Still off until you switch them on under Settings → Standings.

- **A Discord message for new ones.** Tick *ISK transfer flagged* on a webhook and it hears about them after the nightly scan: who, how much, with whom and why it was flagged, one message per person however many characters it was. Only transfers made after you tick it. Changing the settings finds old transfers all over again, and those are not sent a second time. A message Discord did not take is tried again the next night.
- **Anybody outside the alliance, if you want.** Until now only entities your standings rate badly counted. The new choice adds everybody outside your alliance and needs no standings. A corp without an alliance counts only itself as inside.
- **A list of who never counts**: corporations, alliances and characters, by name or ID. Members of a listed corporation or alliance are left out as well.
- **A member's own characters never count**, whoever they fly for.
- **ISK handed over in a trade window counts**, not only donations. It was the obvious way round.
- **One corporation in the list no longer hides everybody else.** ESI refuses to say who anybody flies for when the list has a corporation in it, so ISK to or from a hostile corp's member SeAT didn't know could pass unflagged.
- **When ESI cannot say who somebody flies for, the scan waits** and asks again the next night, as it already did for a name it could not find.
- What was flagged before stays as it is until you change these settings or press Rescan all history.
- New table `hr_manager_transfer_alerts`; two columns on `hr_manager_donation_flags` and two on `hr_manager_webhook_configurations`.

### 🚢 Forbidden ship contracts

Off until you switch it on under Settings → Standings.

- **Tick the ships members may not sell** (titans, supercarriers, dreadnoughts, carriers, force auxiliaries, capital industrials, freighters) and say whether they may still go to somebody inside your alliance or not go on contract at all.
- **HR looks every 15 minutes**, as often as SeAT asks for contracts, so it can catch one while it is still up. What it finds is on the player page: which ship, for how much, to whom, and what became of it.
- **A Discord message for new ones.** Tick *Forbidden ship on contract* on a webhook. One message per person, only for what HR finds after you tick it.
- **Giving a ship to somebody who asked for it on their own contract counts too.** Contracts in the name of the corp count and say so. A contract to a member's own character never does.
- **It starts from now.** Switching it on or changing the rule leaves everything finished before then alone. A contract that is still up counts, because somebody can still accept it.
- **What it cannot see:** members without a working ESI key, unless SeAT gets the contract through their corp, and ships handed over in a trade window.
- `hr-manager:scan-contracts` does the looking. New table `hr_manager_ship_flags`; two columns on `hr_manager_webhook_configurations`.

### 🌙 Moon mining on the player page

- **A box with how a player mines your moons**: how many of them in the last 90 days, on how many days, during how many chunks, for how much ISK, and when they last did. All their characters count together. It needs Manager Core and Mining Manager 3.0.1 or newer, and stays away without them or when there is nothing to show.

### 🔔 Handler pings

- **Handlers can be pinged when an application changes status.** Two recruiters on one application had to reopen it to see that the other had moved it. Tick *Status change, ping its handlers* on a webhook: it @-mentions the people handling that application, never whoever made the change and never the channel's role. It covers a change taken back by a director and an applicant who withdraws. Off until you tick it.
- **Enable Webhooks off now stops everything HR sends by itself.** The ping about a new note and the welcome for a new member still went out. A welcome waits up to a week for the switch to come back on. *Ping handlers*, *Send welcome* and the Test buttons work either way, and Diagnostics warns while the switch is off.
- **Slack gets the whole message.** It only got the text: no title, and none of the details under it on Discord, like who changed a status or when a survey closes. Bold words came through with two asterisks around them, and a ping named nobody who had linked Discord.
- **A note can no longer ping anybody but the handlers.** "@everyone" or a role mention written in a note went out as a real ping with it.

### 🔑 What members have to grant

- **Require a minimum, track the rest.** When a plugin adds a scope and you put it in your login profile, everybody who logged in before that counts as missing scopes, although everything HR needs is there. Make an SSO profile in SeAT with only what you can't do without, pick it under Settings → SSO & Scopes → Member token requirement, and tick the others under **Also track, without requiring them**.
- **Corp Health and the weekly digest break it down**: which required scopes are missed most and by how many, and for each tracked profile how many members cover it, who falls short and over what.
- **Scopes a plugin added are marked**, there and in Settings, which also warns when the profile you require has any. SeAT doesn't keep which plugin a scope came from, so HR can't name it.
- The new profile is only measured against. Don't make it the default in SeAT, or members would log in with fewer scopes.

### 📊 Corp Health

- **Corp-wide activity counts people, not characters.** One player with five parked alts read as five people going quiet, so a corp full of alts always looked half dead. Each person now counts once, by whichever of their characters in the corp was on last, and the flagged list has one row for them. A character that is not in SeAT still counts on its own, because there is no telling whose it is. The dormant-character bar further down still counts characters, as it says.
- **Ratters are no longer made to look poor.** What somebody earned was the corp's cut of their ratting next to the full value of what a miner dug up. It is now what ratting and missions paid them since they joined the corp, plus what they mined. Expect more ratters under Untaxed Earners than before: they earned that much all along.
- **"Active but not paying" goes by mining only.** The corp takes its share of ratting before the pilot is paid, so a ratter who paid nothing is in a corp that asks for nothing.

### 🗂️ Recruitment Pages

- **Templates is a tab on Recruitment Pages**, called Form Templates, and no longer an entry of its own in the menu. A form template is only there for a recruitment page to ask, so the two sit next to each other. The old address still opens it.

### 🔌 When another plugin fails

- **One bad night at Corp Wallet Manager no longer clears everybody's wallet flags.** HR took its error for "nothing to report", called those members active, and announced every flag again the next night. Now the flags, and the wallet figures on the profile, stay as they were until it answers again. The same goes for the blueprint hold and Blueprint Manager.
- **Every payment to an unusual recipient is kept.** Only the first one per corporation ever was. It now also says which wallet division the ISK left from, and carries the time of the payment. Payments missed before this update are not added.
- **A contribution drop says how far it fell.** It always read "? vs prior ? (0% drop)".
- An answer HR cannot read no longer breaks the member page, and the wallet panel says Corp Wallet Manager failed instead of saying it isn't installed.
- Exporting the audit log or survey results on PHP 8.4 no longer writes a warning per line to the SeAT log.

### 🧩 Without Manager Core

- **Pages say what another plugin would add to them.** The player, member, Corp Health, Corp Year and My Corp pages have a box at the bottom that names each missing plugin, says what it brings to that page and links to it. Only directors and admins see it, and it is gone once nothing is missing.
- **The player page has a mining panel without Mining Manager**, from SeAT's own ledger: what they mined, where, and what it is worth at SeAT's prices. The Miner badge works from it too.
- **HR no longer judges people on figures it does not have.** Without Manager Core or Corp Wallet Manager, the Corp impact panel called everybody who rats or mines a net giver with 0 ISK paid in, and Corp Health listed them as its lowest contributors. Those figures and those cards are now left out.
- **"Nothing flagged" is only said where something was checked.** Untaxed earners and the wallet anomaly board are hidden when there is nothing to check them against, and the wallet audit says "Not checked" instead of "No flags raised" or "No bill has come due".
- **Pages name the plugin that is missing.** Structure Compliance asked for Structure Manager even when it was there and Manager Core was the one missing.
- **Miners show up on Corp Composition without Mining Manager**, from SeAT's own mining ledger. That covers members with a working key only.
- Somebody who neither paid in nor took out anything in six months is no longer called a net giver.

### ⛏️ Ore value

- **Ore value on the player page includes the current month.** It was read from Mining Manager's monthly summaries, which leave out the month that is still running. It comes from the ledger now.

### ⚡ Faster pages

- **Pages no longer get slower with every year of data.** On my own server, with a few hundred thousand history rows and close to four thousand corporations, Corp Health took ten seconds and a player page four to ten.
- **HR's history has the index Corp Health needed.** It counts who had a wallet warning in the last 30 days, and read every warning ever recorded to find out. Building the index takes up to a minute on a table that size, once, during the update.
- **What tables there are is looked up once per page.** HR asks before it touches anything another plugin may not have brought, and every question listed all of SeAT's tables again, over a hundred times on a player page.
- **The Players list loads its people together**, not one after another.
- **What the corporation got from everybody's ratting is read once every half hour** and shared by all player pages. The wallet journal can only be searched a whole corporation at a time, so each page read all of it for one person. SeAT itself fetches the journal about once an hour.
- **Settings has the list of corporations once.** It was written into every dropdown again, and Onboarding drew its Discord roles for every corporation, which made the page several megabytes. Onboarding now draws the one you pick. Saving still keeps what you changed on the others.
- New index `hr_history_corp_type_time_idx` on `hr_manager_member_history_events`.
- **A suggestion for more speed: memory for the database.** MariaDB takes 128 MB when nobody tells it otherwise, and a SeAT with a few years of data no longer fits in that. The new Performance section in Help works out what would suit your server from its RAM and the size of your data, has a table for other sizes, and says where to put it so an update doesn't undo it. Only SeAT admins see it, and Diagnostics has a row for what the database has now.
  - It is optional. HR and SeAT work without it.
  - In my tests HR's slow pages took 45 to 90% less time with 8 GB in place of 128 MB, a few years of data and nothing else changed. Pages that were quick already stayed about the same.
  - What it brings on your server depends on the server, its disk, your data and what else runs on it. Watch the memory and the pages for at least 7 days after the change, and take it back if it doesn't help.

### 🧹 Small things on the pages

- **Corporation dropdowns start with the corporations HR looks after.** An admin used to get every corporation SeAT ever came across in one alphabetical list, close to a thousand on my server. The rest are still there, below.
- **The list of webhooks in Settings shows everything a webhook is ticked for.** Handler pings, the welcome message and a few others were missing from the list. They were sent all along, and the edit form always showed them.
- **Corp Health follows a new token requirement straight away.** It kept showing the old one for up to five minutes after saving.
- **Saving a form in Settings keeps what the page can't show at the moment.** With SeAT Connector or SeAT Broadcast switched off, saving Features forgot the sensitive Discord roles, and saving Onboarding forgot the care team roles of the corporation on screen. A standings profile SeAT no longer had went the same way. They now stay on the form, marked as not in the list, until you untick them.
- **The page numbers of a long list fit on a phone.** On the Activity Log they pushed the whole page wider than the screen.
- **A new version's styles show up straight away.** The stylesheet had the same address in every version, so browsers and Cloudflare could go on using the old one for hours after an update.
- **Searching Help says when nothing was found**, instead of an empty page.
- **SeAT's edit page for a user opens again for somebody handling an application.** With Recruiter Access on, a handler gets a temporary role limited to the applicant's characters. SeAT prints the name of each of those characters on that page, HR only wrote their ids, and the page failed with an error 500 until the application closed. HR writes the names now. Roles that are already there get them in the next nightly sweep, or straight away with `hr-manager:sweep-access-grants`. What a role gives access to doesn't change.
- **A restart in the middle of a voice check is no longer logged as a failed job.** The queue hands an interrupted check out again a quarter of an hour later, and Laravel then wrote "PollVoiceStates has been attempted too many times" though nothing was wrong. HR now lets that one go: its minute has passed, and the next check covers the same members. A real error is still logged.

### 📖 Help and Diagnostics

- **Diagnostics is for SeAT admins only, and in the menu for them**, right above Settings. HR's own Admin permission does not open it any more. Help only mentions it to people who can open it. Settings → Notifications still has a test for each webhook.
- `hr-manager:diagnose` goes through every table HR has. It was missing the newer ones, so a pending migration could look fine.
- **Diagnostics says whether the token watchdog is armed**, under Settings Health: what sets it off, how long until the purge and what happens to squads. It warns when the watchdog is switched on but set up so it can never act, and when it has not looked for lost keys in the last hour.
- **Diagnostics shows what became of the events other plugins sent**, under System Validation. Each event has when one was last sent, when HR last stored one and where it shows. It warns when HR failed on them, with the error, and when some were sent and none was ever stored.
- **Diagnostics covers what is new in this version.** Settings Health says when no role has the Member permission, so members can't open My Corp yet, and when a tracked SSO profile is gone from SeAT. Data Integrity says when the figures behind Corp Year were last built. The Ecosystem Map lists what My Corp, Corp Year and survey votes take from each plugin.
- **Diagnostics checks every table HR Manager makes.** Ten older ones were never on its list, so a migration that failed there went unnoticed.
- **What's New in v1.1** in Help tells what this version adds, by subject.
- **Diagnostics fits on a phone.** The messages ran off the right edge.
- **Help and the README say how to support my work.** I'm an EVE Online Partner, and Help's Overview and the README have my creator code for the EVE Online store.

## [1.0.2] - 2026-12-14 - Roll Call

**Compatibility: backwards compatible.** Nothing already recorded is changed or recounted, apart from the repair that removes intel notes filed twice. The migrations only go forward, so there is no downgrade to 1.0.1 short of restoring a backup. Update Corp Wallet Manager to 3.0.3 before HR Manager or together with it. An older one still works, but the Diagnostic page reports a missing capability until then.

### 🎧 Game and comms tracking

- **When did they last play, and when were they last on comms?** HR now keeps a history of both. The player profile has a **Game and comms time** panel: last in EVE, last in voice, whether they are in either right now, and hours in each over the last 7 and 30 days. Corp Health → Composition splits the roster into *playing and on comms*, *playing, not on comms*, *on comms, not playing* and *neither*, with the two middle groups listed by name, most recent first. All of a player's characters count together, so time on an alt is time played.
- **EVE sessions cost nothing extra.** They are copied out of the online status SeAT already keeps for each character, every 15 minutes, with no ESI calls of HR's own. A character needs `esi-location.read_online.v1`. SeAT refreshes that status about once an hour, so a short session between two refreshes can be missed and a session ends at the last time the character was seen online, not the exact logout. On by default.
- **Discord voice rides on SeAT Connector.** Connector already knows which Discord account belongs to which member and already runs a bot in your guild, so HR borrows both rather than asking for a second bot. Once per poll interval it asks Discord whether each linked member is in a voice channel. Off by default; switch it on under **Settings → Activity Tracking**, and tell your members in your corp rules that voice presence is recorded, because HR does not tell them individually.
- **The poll interval is yours to set, with advice for your size.** 5 minutes suits a corp or a small alliance (up to about 1,500 linked accounts); 10, 15, 20, 30 and 60 minutes stretch that to 18,000. The token is shared with Connector, so HR holds itself to 10 requests a second, a fifth of what Discord allows a bot, and keeps 40% of that in reserve. Discord does not publish the limit for this endpoint, so after the first poll HR reads the one Discord reports and sizes against it if it is lower. The settings page works out the advice for your own member count, and Help has the table.
- **It stays clear of Discord's IP ban.** In a channel the bot cannot see, Discord still says the member is in voice but refuses to name the channel, and those refusals count toward a limit of 10,000 per ten minutes, past which Discord bans the server's IP and SeAT Connector goes down with it. HR counts them and pauses at half. Give the bot View Channel and Connect on your voice channels and the count stays at zero.
- **Voice can count in classification.** An hour or more in voice in the recent half of a tier's threshold holds an at-risk member at active, shown as a **VC** badge, the same way the blueprint and buyback signals work. On someone already inactive or dead weight it only adds a **COM** note: a voice regular who has stopped playing is worth a conversation before a purge, not a free pass. It can be switched off on its own.
- **Logins from a member's own token now count as activity.** Logins were only read from corp member tracking, which needs a director token for that corp. A member whose corp has none, and who did nothing else HR could see (no mining, no wallet movement, no ratting), could drift to at risk while logging in every day. SeAT's per-character online status fills that gap. The first nightly pass after updating may move some of those members up a category, and they show as recovered on their history.
- Sessions are kept 180 days by default (90 days to two years) and pruned by the nightly `hr-manager:cleanup`. Two new commands, `hr-manager:record-eve-sessions` and `hr-manager:poll-voice`, are scheduled automatically; `hr-manager:poll-voice --sync` polls one slice in the console and prints what Discord answered. The Diagnostic page's Settings Health tab shows the last poll, the measured Discord limit and anything that stopped a run.
- Two new tables, `hr_manager_eve_sessions` and `hr_manager_voice_sessions`. Nothing existing is altered, and tracking starts from the update: there is no history from before it.

### 🤝 Standings are numbers now, and have their own tab

- **Standings carry a real value.** SeAT's Standings Builder has always held a number per entity, -10 through +10, and HR read those rows and threw the number away, keeping only which side of zero it fell on. So the assessment could say an applicant was blue to a hostile entity, but never *how* hostile, and HR's own list could not express anything but a binary. Entities now sit on EVE's own five-step scale (**-10 terrible, -5 bad, 0 neutral, +5 good, +10 excellent**) with the colour badges to match.
- **Its own settings tab**, under Global Settings. It was a cramped sub-form on the Assessment tab, which is where you configured it but not where it belongs: standings are a corp-wide fact, not an assessment setting. The Assessment tab now carries a pointer to the new home.
- **A hybrid source mode.** Alongside *off* / *SeAT profile* / *HR's own list*, you can now run **SeAT as the baseline with HR overriding it per entity**, the useful shape for most corps, because you are not maintaining a parallel list, only the handful of entities where your corp's view differs from your alliance's. Overrides work **downward** too, so something your alliance rates terrible can be set neutral locally and stop generating flags. Each overridden row shows the SeAT value beside your own.
- **Build the list by ID or by name**, mixed freely, one per line, all taking the same value at once. Type is auto-detected; if you pick one and the entity turns out to be something else it is filed under what it really is and the save message says so, because an entry filed under the wrong category silently never matches anything, which looks configured and does nothing. Adding an entity that is already listed revalues it rather than duplicating it. Rows can be revalued or removed in bulk, and a filter box narrows the table (with "select all" taking only the rows on screen).
- **Your existing lists were carried over automatically**: hostile entries became **-10** and friendly entries became **+10**, on the reasoning that typing an entity into a list called *hostile* is a deliberate act rather than a shrug. Nothing set by hand was overwritten, and **the old settings were left in place untouched**, so a bad import can be re-run rather than reconstructed. Imported entries arrive as bare IDs; a **Resolve missing names** button fills them in.
- Names are read from a stored snapshot rather than looked up live, so a list of a few hundred entities costs nothing to render, and still reads sensibly after an entity closes or ESI goes down.

### 🕵️ Donation flags: ISK moving to entities you rate badly

- **Direct wallet transfers between your members and badly-rated entities are now flagged.** Only `player_donation`, which is a wallet-to-wallet transfer with nothing given back. Contracts and market trades are deliberately excluded: trading with a hostile entity is ordinary commerce and would bury the signal in noise. Someone handing ISK to an entity you rate terrible is a small, specific thing worth a director's attention.
- **Two tiers, because the same transfer means different things at different times.** Anything dated before that human was in your corp is history: a fact on the record, not something they did to you. Anything after they were already inside is highlighted. The join date is **account-level**, so someone who joined on their main a year ago and brings an alt in today is not graded as a fresh recruit.
- **A flag is an observation, not an accusation.** The panel says so, and the framing is deliberate throughout: members trade with people the corp dislikes for ordinary reasons, and the point is to let a director see a pattern rather than convict anyone on one row. A character is rarely rated by name, so where the rating was inherited (their corp, their alliance) the badge says which.
- **The verdict is frozen when the scan reads the row.** EVE's API exposes who someone is affiliated with *now* and never who they were affiliated with on the day of a transfer, so a standing resolved today cannot honestly be re-applied to a two-year-old donation. Each row records the value, where it came from and when it was reached, rather than silently rewriting its own history every time an alliance changes hands.
- **Admin-set ISK floors per tier**, plus which ratings count (terrible only, or bad and worse). Off by default, and configured on the Standings tab because it is meaningless without standings.
- **Built to stay cheap.** A nightly scan writes the findings and every surface reads them; nothing touches the wallet journal on a page render. Each pass reads only journal rows newer than the last one. The exception is the first pass after switching it on, which reads each member's history from the beginning once; `hr-manager:scan-donations --limit` can spread that over several nights.
- **Changing the criteria rebuilds rather than patches.** The scan never revisits a transfer it declined to flag, so raising a floor or widening which ratings count would otherwise leave one list holding findings from two different sets of rules with no way to tell them apart. Settings changes clear and re-derive automatically; after editing the standings list itself there is a **Rescan all history** button, since that edit happens on a different form.
- **An ESI outage cannot silently bury donations.** If a counterparty cannot be resolved the scan holds its position for that character and retries next pass, rather than moving past rows it was never able to judge.

### 🌐 EveWho roster refresh can reach corps nobody has opened

- **`hr-manager:sync-external-rosters` takes a target now.** It only ever refreshed corps that already had a stored roster, and a corp only gets one when a director opens its Members page, so a corp nobody had visited was invisible to it and there was no way to say "do this one".
- Four ways to pick a set, combinable: **`--corporation=`** (name, ticker or ID, repeatable and comma-separated), **`--registered`** (every corp a registered character currently belongs to, the same rule that scopes a non-admin director), **`--landings`** (every corp with a recruitment landing), and **`--alliance=`** (ID or name, merging SeAT's own corp list with ESI's). **`--all`** is the union of those plus everything already seeded.
- **Corps SeAT already has a roster for are skipped**, with a count saying so. The Members page only falls through to EveWho when neither roster table holds the corp, so pulling one of those fetches data that would never be displayed. `--include-tracked` overrides.
- The run **previews what it resolved and asks before spending a request**, since these selectors can reach a lot of corps and every one is a call to a third party. `--yes` skips the prompt, and a scheduled run never prompts at all.
- A corp EveWho knows nothing about is now **reported as empty** rather than counting as a silent success.
- **Scheduled behaviour is unchanged**: with no selector it still refreshes exactly the seeded corps.

### 🐛 Departed members were still counted in corp stats

- **Somebody you kicked kept skewing Corp Health.** The classifier only ever classifies current members, so it never added a stale row, but nothing removed one either: a player classified dead weight last month and gone since kept counting toward that corp's category totals, tier distribution and health score forever. The longer a corp ran, the more its figures described a roster that no longer existed.
- **Contribution averages had the same fault.** Cached assessment rows are written while somebody is a member and never cleaned up, so reading them by corporation alone folded departed members into the corp's contribution and tax-compliance aggregates.
- Fixed at both ends. **Every count and list on Corp Health reads only the people in the corp now**: a live token on a character SeAT places there, the same rule the classifier picks who to classify by. A kicked member drops out of the category totals, the at-risk and dead-weight table, the tier distribution and the health score as soon as SeAT sees them leave, on existing installs too, without waiting for a pass. That includes a corp with nobody registered left in it, which the nightly prune deliberately skips and whose old rows used to count for good. Behind that, cached rows are cleared **when the departure is detected** and the nightly classifier prunes anything left, so the table itself stays clean without a migration. Contribution averages narrow to the current roster the same way.
- **An account that moves one alt out keeps its classification**, because the human is still a member; only the per-character assessment goes. And a roster that cannot be read is treated as unknown rather than empty, so a failed affiliation sync can never wipe a corp's classifications, which is how the inactive-director alert once managed to flag an entire corp at once.
- Audited the rest of the plugin for the same shape. The Members and Players lists, the classifier's own subject list and the roster tables were already correct; the historical records (membership events, audit log, donation flags, member archives) keep departed members deliberately, because that is what they are for.

### 📁 Former Members

- **People who leave are no longer erased.** A departure deleted HR's roster row, and the player profile decides access from *current* corp membership, so the moment somebody's affiliation changed their whole file became unreachable: you had to know which corp they used to be in and switch to it, assuming you could get there at all. There is now a **Former Members** page, alongside Members and Players.
- **The record is frozen at departure, not worked out afterwards.** Leavers often revoke their ESI key on the way out, at which point syncing stops and their history can be pruned, so a total computed later would quietly under-report with nothing to show it was partial. Captured on the day, it is at least complete as of a date the page can name, and it says so when the token was already gone.
- **Being a former member is derived, never stored.** A rejoin needs no write at all: they reappear on the roster, drop off this page on their own, and go back to Members and Players with their data updating again. Their archived record stays as the history of the membership that ended, so somebody on their third stint has three records rather than one that keeps getting overwritten.
- **One row per person, not per character.** A five-alt departure is one entry with the characters inside it, and tenure is the longest character's rather than the sum, because five alts in the corp for a year is a year.
- Each record holds tenure, where they went, whether they left or were purged, **tier and status as they stood** (recomputed later, days-inactive climbs forever and everyone historical would read as dead weight), and contribution over that stint alone (ISK to the corp wallet, and ore mined in units, which is what the ledger records). Notes, intel and history are linked rather than copied: those are keyed to the account or character and were never at risk.
- **`hr-manager:backfill-member-archives`** reconstructs records for people who left *before* this shipped, from SeAT's corporation histories. Everything it writes is badged **reconstructed** and the page says what that means, because a reconstruction only contains what survived, and presenting it as though it were a contemporaneous snapshot would invite decisions on totals that silently omit whatever was already pruned. Opt-in, supports `--dry-run`, and never overwrites a recorded row.

### 🔑 Members who take their ESI key back

- **The purge button answered 404 for a member with a revoked key.** HR asked for a live token before it believed somebody was in the corp, so for anyone who had taken theirs back the purge, leave of absence, notes and squad buttons all ended on a 404, with nothing in the log. They work now, and so does the player page for a director who is not an admin. For somebody who really is not in the corp, the page says so instead of offering the buttons.
- **A player page opened without a corp in its address showed your own corp**, not the player's, and its buttons then failed the same way. It opens on the corp the player is in, and the links from the member page and the audit pages carry the corp along.
- **Leaving is noticed without a key.** HR found departures by comparing SeAT's member list, which only a Director token keeps up to date. Once the last Director token of a corp was gone, the list froze and everybody on it stayed a member for good. HR now asks EVE's public records, the same corporation history anybody can read in game, about members SeAT can no longer follow. It needs no key, and no answer from EVE means nobody is taken for gone.
- **A departure found late is dated by the day it happened.** The joining and leaving dates, and the corp they went to, come from the public history and go on the Former Members record. Several found at once arrive as one message rather than one each, so the first pass after updating may post a list if a corp's member list has been frozen for a while.
- **Once a departure is recorded, they are out of every count**, even while SeAT's list still names them: member totals, registration, token coverage, roles, last logins and corp activity. Coming back puts them on again.
- **Somebody who revoked their key and then left was reported as "token restored".** The purge was cancelled with a green alert, for a person who was no longer there. It closes as a departure now. An account whose main had revoked its key but was still in the corp had the opposite problem: an alt elsewhere was enough to close the purge.
- **A second purge of the same player closed itself at once** and sent no reminders, because the date they left the first time was still on file. Each purge starts clean. A purge a director sets on somebody the watchdog had already flagged is the director's from then on, and a restored token no longer cancels it.
- **Revoking a key after leaving no longer raises the alarm.** It goes on their history, but there is no access left to warn about and nobody to purge.
- **The Diagnostic page has a Corp member lists check** under Data Integrity, which names the corps with no Director token left to read their members. New members of those corps only show up once they register.

### 👋 Welcome messages and note pings

- **Some new members never got their welcome.** SeAT refreshes which corp a character is in about once an hour, so when the 30-minute delay ran out it could still be naming the corp they came from. HR read that as having left and dropped the welcome. It waits now until SeAT shows them in the corp, which is also when SeAT Connector gives them the role that lets them see the channel, and drops it only for somebody HR has recorded leaving a few hours before. A member list that skips somebody for one refresh no longer costs them their welcome either.
- **A welcome counts as sent only when it was.** One that was skipped, or that the webhook refused, used to be marked as sent all the same. A refused one is tried again, and every welcome that goes out is put on the player's History.
- **Send welcome, on the application.** A card shows whether the applicant has been welcomed, by whom and when, and a button sends the message after showing it to you. It is there once the application is accepted or the applicant is in the corp, and works with the automatic welcome on or off. An automatic welcome waiting for the same person is skipped. The switches in **Settings → Onboarding** say that they are about the automatic one, and switching it off now also holds back welcomes that were already queued.
- **A note by somebody who is not a handler pinged nobody** when the application had one handler. It looked for a second handler before it looked at who wrote the note. Whoever is handling the application is pinged now, whoever wrote it. The author still never is.
- **Saving a note says who was told:** how many handlers were pinged, or that nobody is handling the application.
- **Ping handlers, on a note,** pings them about a note that is already there. To ping only by hand, switch **Handler note on an application** off under **Settings → Notifications** and leave the category on your webhook.

### 🕵️ Intel notes: one dossier per human

- **Adding intel filed the note twice against some characters.** The add form writes to the possible-alts list you type by hand AND, when the include-alts toggle is on, to every character on the same SeAT account. Those two overlap constantly (a hand-listed alt is usually registered too) and each ran its own write loop, so an overlapping character got the identical note twice. A main with five alts produced eleven rows where six were meant. There is one de-duplicated target set now, and a repair migration clears the copies already on disk: same character, author, scope, body and minute, keeping the earliest, with any suspected-alt claim re-pointed at the survivor.
- **A dossier now covers the whole person, not one character.** Notes are filed per character, so opening an alt used to show only that alt's note while the rest of what you know about the human sat on pages you had no reason to visit. Opening any character now shows its own notes first, then the notes on every other character proven to be the same human, each labelled with whose page it came from and linking through.
- **Claimed alt links are shown on the dossier.** Adding intel with a possible-alts list already recorded those claims, but nothing on the intel side displayed them. They appear with their state badge (suspected / confirmed / refuted) and are kept visually separate from the account list, because one is proven and the other is somebody's assertion. Claims never widen which notes are loaded.
- **The intel index has an Open button.** The character name was already a link but styled to look like plain text, so nothing on a row invited a click and a trimmed note was as far as you could get. Rows now carry an explicit action, the name reads as a link, and a note longer than the trim says so.
- Scope visibility is unchanged throughout: widening the character set does not widen what a viewer is permitted to read, because the filtering happens inside the query.

### ⛏️ Mining Manager on a player's page

- **Bills and theft incidents read properly on History.** A Mining Manager bill raised, invoiced, paid, overdue or let off, and a theft incident opened or closed, each have their own label and icon, and the detail is said in words ("overdue tax", "paid up", "false alarm", "late") rather than as a key. Mining Manager sends the paid, overdue and let-off bills and the closed incidents from 3.0.0.
- **A mining event's start and completion were dropped.** History filed Mining Manager's events under the mining event's own id, which its announcement, start and completion share, so the last two looked like repeats of the first. Each is filed under the key Manager Core gives it now. Mining Manager sends these from 3.0.0, so nothing was lost before.
- **Mining counts toward a member's last activity.** The last-activity date read a Mining Manager table that does not exist, so mining never moved it. It now takes the last day the character mined from the mining ledger.
- **Mining was counted twice where both of Mining Manager's sources saw it.** When a character's own records and a structure's observer report the same mining, Mining Manager keeps one ledger row and sets the other aside. HR read the set-aside rows too: in a player's top ores and systems, mining engagement and moon ore value, the corp's miner count, and the archive kept when someone leaves. They are left out now.
- **A bill let off still marked a member down.** Tax compliance counted Mining Manager bills a director had waived or exempted as owed and unpaid, so a member could drop in compliance, or show as an untaxed earner on Corp Health, for a bill nobody asked them to pay. Mining Manager counts those bills as never billed, and HR does now too.
- **Tax compliance dropped the day a bill was raised.** A bill counted as unpaid from the moment Mining Manager raised it, so everybody looked behind until they paid. A bill counts now once it is paid in full, or once its due date has passed by Mining Manager's own rule. One paid in part and late counts for the share paid. The figure moves the next time a member's assessment is refreshed.
- **A bill waived in part read as part unpaid.** Mining Manager 3.0.1 can waive a share of a bill and collect the rest. HR compared what was paid with the whole bill, so a member who paid everything asked of them still fell short. The waived share is no longer counted as owed.
- **The Wallet Audit panel hid a compliance of 0%.** A member who had paid nothing on their bills showed a grey dash, as if there were no figure, instead of a red 0%.

### 💰 Wallet flags and tax compliance

Most of these come down to HR looking for figures under names Corp Wallet Manager does not send, so a flag or a panel stayed empty without an error. They are read under the right names now, with any Corp Wallet Manager from 3.0.0. Nothing already recorded is changed: flags and totals follow from the first nightly pass after updating, so the Corp Health totals can shift that night.

- **TAX and VTX never showed.** Nobody was flagged, however little they had paid. TAX, under 50%, moves an active member to At Risk, and VTX, under 30%, moves them to Inactive even if they play every day. Members on leave or on the alliance-tax list are left out. It is not announced on Discord.
- **One count of the bills, everywhere.** The player table, the member and player profiles, the Wallet Audit and the Corp Health cards each had their own idea of compliance, so the same member could be at 100% on one page and 0% on the next. All of them now use one count of the Mining Manager bills that are paid or past due. A player pays as one: what all their characters paid against what all of them were billed, so a small bill missed on an alt no longer marks down a member who pays, and a mining alt that never pays is no longer hidden by a main that does.
- **Nothing due yet is not 100%.** A member whose only bills are still inside their time to pay shows what was billed and no percentage, and does not lift the corp average.
- **NEG adds up the account, and has one rule.** It counted characters instead of ISK, so two alts slightly up hid a main far down. It is now what the whole account took out against what it paid in over six months, and only for accounts that have paid in less than 1B ISK ever, which is the rule the anomaly board already had, so directors who move corp ISK are not flagged. The net position on the profiles and the Wallet Audit was always empty or 0 and shows now.
- **SWD flagged every director as silent,** including the ones moving corp ISK, as soon as Corp Wallet Manager could tie any payment to somebody. It flags only a director with none of their own.
- **STL lifted by itself after a year.** Somebody who had paid nothing in for twelve months dropped out of the window HR looked at and came off the flag. It stays until they pay in again.
- **STL and NEG are put on a member's history once,** when they start, like TAX. They used to add a line every night for as long as they stood.
- **Corp Health's wallet cards are about the people in the corp.** Members who had left, and corporations the wallet had paid, were listed as anomalies and lowest contributors. Corporations are on the outflows card, where they belong. A miner who never paid the corp anything was missing from all of them and is listed now, untaxed earners count mined ore as the card always said, and an alt on the alliance-tax list lets the whole account off there too. The totals above the cards cover the same people as the cards.
- **Untaxed earners and the anomaly board stopped counting at 15.** The number on both cards was how many were listed, not how many were flagged, and which 15 made the list was close to random where many were on 0%. Both show everybody flagged in the number, and list whoever earned most untaxed, or took or owes the most, first.
- **Every member was ranked in the bottom 25%.** The contribution rank asked for a period Corp Wallet Manager does not have and got a 0 back. It ranks the last three months now, and somebody who has left shows no rank on a new application.
- **The Wallet Audit always said no flags were raised.** It looked for them in a table that does not hold them. It shows the player's own flags, and VTX counts as one finding rather than two.
- **More of the Wallet Activity panel fills in:** the twelve-month activity strip, the top categories, what each recent entry was for, and how many months they paid in since their first contribution. The trend against the prior three months was a hundred times too small. Recent withdrawals on the Wallet Audit are found behind any number of bounties.
- **Income/tax ratio is now the mining tax rate paid:** mining tax against what they mined over the same six months. It was measured against everything the member had ever paid in, so a ratter who does not mine read 0% in red and a generous donor read worse for every donation.

### 🎯 Ratting Manager on member and player pages

- **Ratting comes from Ratting Manager where it tracks the corp.** With Manager Core and Ratting Manager 1.0.1 installed, the Activity breakdown shows **Ratting received**, what the member got with ESS included, and **Ratting tax paid to corp**, what they paid the corp. A member with no wallet token counts too: Ratting Manager works their income out from the corp's cut. The Ratter badge and the Corp Health Ratters count go by the same figure.
- **Only ratting done for that corp counts.** Ratting Manager answers per corp, so a recruit's ratting for their previous corp is not in it. For a corp Ratting Manager does not track, and without Manager Core or Ratting Manager, what a member received is the bounties and ESS in each character's own wallet, and the tax is read from the corp wallet. ESS used to be left out there.
- **Ratters who stop or leave show on History.** With Manager Core 1.2.1, *Stopped ratting* goes on a player's timeline when a regular ratter goes quiet, and *Left the corporation while ratting for it* when a ratter leaves a tracked corp, with the exact time where the corp history has it. Only what happens after Ratting Manager is updated is sent.
- **"Total Ratting Income" is now "Corp Cut of Ratting & Missions".** It is what the corp took of their bounties, ESS and mission rewards, and the member profile, the player impact panel and the Wallet Audit had called it ratting income. ESS was missing from it, and one member could have a different ratting tax on two panels of the same page. Every panel takes it from one place now.
- **Combined income on the Wallet Audit is income.** It added everything the member had ever paid in to the corp's cut of six months of ratting. It is ratting received, mission rewards and mining value over the last six months now, with what reached the corp listed on its own under it. A ratter whose wallet SeAT cannot read, in a corp Ratting Manager does not track, shows a dash rather than 0.
- **Ratting tax counts as paid in.** Corp Wallet Manager before 3.0.3 missed most of it, so somebody who only rats could read as never having paid the corp anything, and be flagged STL or NEG for it. HR adds what the corp wallet holds for those months to lifetime contributed, net position, the trend, the contribution rank and the Corp Health wallet cards. Nothing stored in Corp Wallet Manager changes.

### 📖 Help and Diagnostics

- **Plugins & Ecosystem, a new page in Help.** It lists every plugin HR Manager works with, says which ones this server has, and what each adds. Features that need another plugin have a box of their own under Key Features, red while Manager Core is missing and yellow while only an optional plugin is, so it is plain what a server is missing and why.
- **What's New and the changes in this update** are on the first page of Help, and what this release adds is marked in the sections about it. Former Members has its own section under Players & Members.
- **Searching Help looks through every section.** It only looked through the open one.
- Help said HR Manager takes prices from Manager Core and reads Mining Manager through it. It does neither.
- **The Diagnostic page and `hr-manager:diagnose` check Ratting Manager too**: whether it is installed, whether it answers what HR asks it, and whether its events are subscribed to. A test now holds both lists to the connections HR really has.

### ⚡ The nightly classification pass

- **Classifying a big corp took over an hour.** Measured on a 564-player corp: 118 players in 17 minutes, eight to nine seconds each. The cost was one call per character to Corp Wallet Manager's ratting figure, which SeAT's schema makes expensive — `corporation_wallet_journals` is indexed on corporation, id and date but not on the second party, so asking it about one character scans that corp's entire journal. HR did that per character, per corp, every night.
- The same rows now answer the whole roster in **one grouped read**, kept for the rest of the pass. A player is classified once per corp they hold a character in, so an account with alts spread across six corps was recomputing the identical activity figures six times over; it resolves once now.
- **The classifier stopped building a player profile it never read.** It called the profile-page builder for three fields and paid for tier resolution, token badges, note counts, a per-character corp-history walk and a per-alt wallet rollup, then threw all of it away.
- **Last activity still reads every source it always did**, the corp-side bounty rows included. Those are not redundant with a character's own journal: a member whose wallet scope is missing or revoked has no personal entries at all, and the corp's record of paying them is then the only evidence they were out ratting. Checked character by character against the old result, that case among them.
- One deliberate change: the ratting signal **no longer needs Manager Core**, since it comes straight from SeAT's own table. On an install without Manager Core a member's last activity can now read more recently than HR used to think, never less.

### 🧪 Tests

- Unit tests for the figures the classifier runs on, and checks on the source itself: Blade directives closed the way Blade reads them, language keys that exist, migrations named as Laravel needs them, index names inside what MySQL allows, nothing writing to SeAT's tables beyond the few interfaces SeAT expects a plugin to drive, every command registered, and the schedule matching the list the Diagnostic page checks it against. They need no SeAT and no database, and run on every push on PHP 8.1 to 8.4.
- One check exists because of a fatal that took every container down on boot. Symfony's `Command` declares a set of methods public, and narrowing any of them is an error at class-load rather than at call, so `php -l` says nothing and the plugin fails to install instead of the command failing to run. Every command is now read for it.
- The activity tests count reads as well as checking answers. A read per character and a read per batch both give the right figure, and the difference between them is the entire reason the batched read exists, so the cost is asserted rather than assumed.
- Each check was confirmed to fail when the thing it describes is broken, rather than only to pass when it is not. That is what turned up a gap in one of them: the test for a bounty paid by a corp somebody has since left was passing on the query's corp filter and never reaching the guard it was written for.
- The tests run on Carbon 2, because SeAT 5 does. Since December, Composer refuses every Carbon 2 release over two advisories about functions that slow down on a very long format or duration string, and no Carbon 2 release fixes them, so the test install lets Carbon 2 past those two only. HR never calls either function, and a check fails if it ever starts to.

### 🐛 Fixed

- **EveWho rosters were silently capped at 500 members, and cost 20 requests to get there.** EveWho's corplist endpoint ignores its own pagination parameter: every page number returns a byte-identical page 1, while the response still reports `pages: 2, has_next: true`. HR followed `has_next`, so it re-fetched page 1 until it hit the 20-page safety cap and finished with the 500 rows the first request already had. Verified against a 717-member corp on 2026-08-13; `?page`, `?p`, `?offset` and `?start` all behave the same way.
- The loop now checks whether a page **actually advanced** (by the page number it reports, and by whether it contributed any new characters) and stops when it did not. That takes the same corp from 20 requests to 2, and it keeps working unchanged if EveWho ever fixes their end.
- **The EveWho roster is now merged with SeAT's own affiliation data instead of replacing it.** Switching a corp to the back-fill used to swap the roster source wholesale, dropping any character SeAT already placed in that corp. Those are disproportionately your *registered* members, which is precisely who a director needs on the page. The two are unioned now, so coverage can only go up. Rows carry which source they came from, and the EveWho badge still only appears on characters that genuinely came from EveWho alone.
- **The shortfall is measured against ESI, not EveWho.** `/corporations/{id}/` is public and unauthenticated: the member *list* needs a director token but the *count* does not, so CCP's own figure is available as a yardstick. On one corp checked while writing this, ESI said 719, EveWho 717 and zKillboard 702; only the first is not an aggregator's estimate. EveWho's `total` is still used as a fallback when ESI is unreachable.
- **A truncated roster now says so.** The command names the corp, both figures, and the split between sources, so when a pull comes back short rather than letting 500 read as the corp's real size. A public source can only infer membership from public activity, so it is always a little short; a director token with `read_corporation_membership` remains the only way to see a full roster.

- **The Diagnostic page was not checking one of the scheduled commands.** `hr-manager:warm-player-profiles` has been on the schedule since it shipped but was missing from the list the health check compares against, so had it ever fallen off the schedule, nothing would have said so. That list and the schedule are now held to each other by a test, which is how this turned up.

- **Corp Health's Access tab failed with a 500 error for a corp with nobody registered.** When no account in the corp had a live token, the access summary returned early without its list of people, and the page could not render. It has been that way since 1.0.0. The early return is gone, so a corp like that now opens the tab and lists its tracked characters that have no SeAT account, with the counts to match. A test now holds every return to the keys the page reads.

- **Portraits in a player's identity list never showed.** The page asked EVE's image server for a size it does not serve, every request came back refused, and the broken images hid themselves. It asks for one the server has now. Broken since 1.0.0.

- **Buyback offers stopped counting in June.** HR listened for `buyback.offer.published`, which Buyback Manager stopped sending when its quotes moved to appraisal keys, so the Offers figure on a player's Buyback panel and on Settings sat at zero. A contract that finds its quote is the offer now: HR reads Buyback's `buyback.contract.matched` and `buyback.contract.flagged`, one offer per quote, and a completed contract links back to its offer through the same key. Offers count from the update on; nothing before it is filled in.

- **Buyback Manager's tables were read under names it no longer uses.** Buyback Manager 1.0.0 renamed its tables to `buyback_manager_*`, so three things found nothing: a programme set up but not yet traded was missing from Settings → Buyback Contribution, a new buyback did not refresh a pre-warmed player profile, and `hr-manager:backfill-buyback` seeded nothing. They read the current tables now, and the profile refresh watches HR's own buyback record, which is what the panel shows. The backfill only adds what is missing and never changes a row that is already there.

- **A completed contract whose key matched no quote counted as a 0 ISK buyback.** Buyback Manager leaves those out of its own totals, and HR does now too. One already recorded stays as it is.

- **Recruitment pages lost their styling on a server with a strict content-security policy.** The Classic and Minimal landing templates loaded Bootstrap and Font Awesome from public CDNs, which a strict policy refuses, so the page came up unstyled. They use the copies SeAT already serves now. Broken since 1.0.0. The warning icon on the apply page for a visitor who is not signed in never showed either, because it used an icon name SeAT's Font Awesome does not have.

- **The Add Note dialogs on applications, members and players could stop taking clicks.** They opened inside SeAT's page wrapper, where the backdrop can end up on top of the dialog. They move to the top of the page before they open now, and so does the dialog for moving a character to another player.

- **The banner on a recruitment page ran over the text below it.** On a screen of normal height the Classic, Industrial and Showcase templates squeezed the banner smaller than its own content, so the Apply button sat on top of the body text, and a long intro pushed the title off the top of the page. The banner is as tall as what is in it now. Broken since 1.0.0.

- **An applicant's other characters never showed on their application.** The lookup asked SeAT for a column it no longer has, failed, and left the section out without saying so. The assessment lists every character on the account with its corporation now, and marks the ones in an NPC corporation. Broken since 1.0.0.

- **Messages showed twice.** Saving something put the same green or red line on the page two times on most pages, once from SeAT and once from HR.

- **A bill reopened, paid in part or never sent read wrong on History.** A bill Mining Manager opens again shows as *Mining tax bill open again* with what it was before, a late one that is partly paid says so, and an invoice no webhook took reads *raised, not sent* instead of sent.

- **Filtering the role picker by source lost roles.** A Discord role known to both SeAT Broadcast and SeAT Connector only showed under one of them.

- **The apply page offered Discord to somebody who could not apply yet** with "Join our Discord while we review your application". It says "Join our Discord server" there now.

- **HR Manager told ESI and Packagist its version was "unknown".** It looked its own version up under a setting that does not exist. Help falls back on the same setting when Composer cannot say, and showed 0.0.0.

### 🔔 Changed

- The **conflict precedence** setting (corp-vs-alliance) moved to the Standings tab with the rest of it. Its meaning is unchanged, and it is now documented alongside the *source* precedence it was easy to confuse with: source precedence is HR over SeAT in hybrid mode; conflict precedence is about one entity whose corp and alliance are rated differently.
- **HR Manager announces itself to Manager Core.** With Manager Core 1.2.1 or newer, its Diagnostics shows which version is installed and when it last checked in, and its Watchdog warns if HR Manager stops loading or a link to it breaks. With an older Manager Core nothing is sent.

## [1.0.1] - 2026-08-11

### 🐛 Fixed

- **Re-adding a previously cleared character silently did nothing.** A character can only hold one row per list per scope, so re-listing someone who had been cleared updated that cleared row — but never set it back to active, and the active-entries filter then hid it. The character simply failed to appear on the list, which was easiest to miss when adding a cleared main alongside a new alt: only the alt showed up. Re-listing now starts a fresh episode properly. **No history is lost** — every add and every clear writes its own timeline event, so a character's record still reads *added → cleared → re-added*, each with its actor and reason, and the re-add is labelled as a re-listing naming the date the previous episode ended.
- **A profile kept showing the old character list.** The player profile reads a cached bundle, and the read path returned it without ever checking whether the account's characters had changed — so moving a character between SeAT accounts, or a fresh auth, left the alt missing from HR until the cache aged out (up to 24 hours with pre-warm on). The bundle is now invalidated when the account's character set no longer matches, at the cost of one indexed lookup per view. Activity figures still ride the cache, which is what it is for; the character list does not.
- **Merging two player identities spawned an empty one.** The merged-from identity was soft-deleted, but it was still the identity keyed to its own SeAT account — so the next lookup for that account found nothing and created a fresh, characterless identity, one per merge, with no hint of why it existed. The merged identity is now **kept and pointed at the winner** instead. Its profile carries a banner naming the player it was merged into, who did it, when, and the merge note, and its row on the Players list is badged. Both make clear that **an HR merge is internal to HR and changes nothing in SeAT** — SeAT still holds two accounts, which is why both keep a row — and point at the real remedy: transferring the characters onto one account in SeAT, after which HR follows on its own. Characters newly authed on a merged account are mapped to the human it was merged into, and merge chains resolve through to the end (with a cycle guard).
- **Every auto-linked character had two identity mappings.** Resolving a character called the SeAT-account sync — which already maps every unmapped character on that account — and then mapped the same character a second time, so each one showed twice in the identity audit trail and counted twice on its identity. The redundant call is gone, mapping creation now refuses to open a second mapping for a character that already has one, and a repair migration removes the duplicates already on disk (keeping the original row, so the audit trail reads as it should have all along). Only exact duplicates are touched — two open mappings pointing at *different* identities are a genuine conflict for a director to resolve, not something to clean up automatically. Impact was display-only: the apply-form "unauthed characters" warning already de-duplicated, so no decision was ever taken on a doubled list.
- **"Director X is inactive for 0 days" false alerts.** The *silent wallet director* check (a director who is still logging in but has no corp wallet activity attributed to them) was reusing the **Inactive Director** alert's message, which reported a days-inactive figure that is 0 on that path by definition. It now has its own message that says what it actually means and quotes the attribution window instead.
- **Mass false-fire of that alert.** The detection treated an empty attribution result as "this director did nothing", so when Corp Wallet Manager returned no attributed rows for the corp at all (not synced yet, or nobody cleared the ISK floor in the window) **every** director was flagged at once. An empty result is now treated as "unknown" and flags nobody.
- **Corp Health "Inactive directors" judged characters instead of people.** A director whose account was active still appeared in the list because one of their director characters was dusty — the panel contradicting its own Status column, which read ACTIVE for the same row. It now judges the **person**: an account the classifier calls active is not an absent director, no matter how long one of its characters has sat idle. Unauthed directors (no SeAT account to judge) still fall back to character logons, which is what this panel exists to catch. Characters skipped this way are summarised in a note above the table, so the dormant-character signal is not lost.
- **A completed purge never closed itself.** When HR detected that a marked-for-purge player had left the corp it stamped the departure but left the record open, so the purge board kept listing someone who was already gone and their profile kept the red **"Strip in-game roles NOW"** banner up long after the kick. A detected departure now closes the purge properly. Purges that departed before this fix are closed by a sweep on the next purge-board load or reminder run, so nothing stays stuck.
- **Inactive-director rows reported the wrong figure.** A person's row headlined their **darkest** director character, so someone whose main director character was 59 days dark was shown as 251 days on the strength of a long-retired alt. Rows now show the most recently flown director character (the person's real state), and the list ranks by how long the human has actually been gone. The per-character breakdown still shows each character's own figure.

### 🔔 Changed

- **Director with no wallet activity is now its own notification category**, separate from Inactive Director, so the two can be routed to different channels and silenced independently. It is **off by default** on every webhook, including existing ones — turn it on per webhook in Settings → Webhooks, with its own master switch in Settings → Notifications.

### 🚫 Blacklist standing on the player profile

- **The player profile now warns when the person is blacklisted.** It already showed every other status a director might act on — tier, LOA, purge state, wallet flags, dormant alts, access depth — but not the one most likely to stop them. An active blacklist entry on **any character of the account** now raises a banner above everything else, naming the character, severity, scope, reason, expiry and when it was added, linking through to the dossier.
- **Possible alt links show as a flag, not a warning.** A standing claim that this player is (or has) somebody else's alt appears on the profile in amber whether or not anyone here is blacklisted — because a claim that this person is the alt of a blacklisted character is exactly what a recruiter needs told before they act. It reads as information rather than a verdict, states the claim direction plainly, carries its verdict badge, and flags when the character on the other end **is** blacklisted.
- Deliberately narrow: the red banner is **active blacklist only**. A cleared entry is history and lives on the timeline; whitelist standing is not a warning. Entries are scope-filtered exactly as the Watchlist page filters them, so the banner can never reveal an entry that page would hide.

### 💬 Handler notes notify the other handlers

- **A note on an application now pings its handlers.** Joining an application's handler list has until now been display and access only — it subscribed you to nothing, so two recruiters working the same applicant had no way to know the other had written something without reopening the page. Adding a public note now @-mentions the **other handlers on that application**, with the webhook's **role mention deliberately suppressed**: the channel isn't the audience, the co-handlers are.
- **The author is never pinged**, which also makes it self-silencing — a lone handler talking to themselves notifies nobody, and it starts working the moment a second person joins.
- **Private notes never notify.** A private note is a recruiter thinking aloud, and pinging someone about text they may not be permitted to read is worse than silence.
- Its own category (**off by default** on every webhook, with a master switch in Settings → Notifications). Without SeAT Connector the note still posts, naming the handlers in plain text rather than pinging them.

### 🎯 Whole-account blacklist / whitelist / intel

- **Add every character on an account at once.** The blacklist / whitelist and intel forms each gain an *also add this character's known alts* option: tick it and the same entry (same reason, severity, scope, expiry and alert settings) is filed against every other character on that person's account. One spy gets listed as a **person**, not as however many alts the director happened to remember.
- **Same human only, and only when proven.** Alts are resolved from a shared SeAT account (`refresh_tokens.user_id`) or an HR player identity — never from name similarity, shared corp, or any other guess. It can't span different people by design, and does nothing at all when the character isn't linked to an account HR knows, which is the normal case for an outsider. Characters reassigned away in an account takeover are excluded, so a pilot who changed hands is never swept in.
- **For someone who was never in SeAT**, there is no account to expand and no way for HR to discover their alts — EVE's API exposes no account concept at all, so nothing can prove the link. The forms therefore take a **main character plus a list of possible alts** (one per line, names and IDs mixed freely). Each alt gets its own entry carrying the same settings, annotated *possible alt of &lt;main&gt;*. A line that won't resolve is reported and skipped rather than discarding the ones that worked; capped at 50 per submission.
- **Possible missing alts.** Once a person's account is visible, HR compares it against what has actually been listed and names any characters covered by neither an entry nor a claim — the alts a director never knew about when they filed the original block. Shown on the player profile and the watchlist dossier, and only when part of that human *is* already listed, so a clean player never sees it.
- **Those claims settle themselves.** A possible-alt link is recorded as a **claim**, not a fact, and `hr-manager:reconcile-suspected-alts` re-checks it daily. Once both characters appear in SeAT: the same account **confirms** the link, and two different accounts **refute** it — flagging that somebody was listed on an assumption that turned out to be wrong. Until then it stays *suspected*. Entries carry a state badge on the list, and the verdict is written as an **HR Alt link** note on the main's profile. Claims are held in their own table, deliberately never written into HR's authoritative player-identity mappings, so an unverified suspicion can't leak into surfaces that assume certainty.
- The confirmation **names every character added**, and each entry remains individually removable, so an unwanted one is one click to undo. The audit log records the alt list alongside the original entry.

### 📋 Copy character names

- A **Copy names** button on the application's director card and on the player profile's character list, putting every character on the account onto the clipboard one per line — ready to paste straight into an alliance blacklist check, a spreadsheet, or an in-game search. Falls back to the legacy copy path on plain-HTTP installs, where the async clipboard API isn't available.

### 📊 Active vs dormant characters

- A new **single stacked bar** on **Corp Health → Composition** showing what share of the corp's characters are flying versus dormant, with a headline **% active / % dormant** split and a per-band legend (active / at risk / inactive / dead weight / no logon data). Reads the roster-activity data the page has already built and cached, so it adds no queries no matter how large the roster is.
- Deliberately **character-level**: it answers "how much of our character base is dormant", which is a different question from "is this person active" — the latter is judged per account by the classifier and is what actually drives purge and notifications. The footnote spells that distinction out so the two are never confused.

### 🪦 Purge completion record

- **A closed purge now writes its whole arc to the player**, as a history event and a plain-English note on the profile: who scheduled it and when, the date it was due versus the date the player actually left (flagged on time / N days early / N days late), whether it came from the security auto-purge, the reason, and whatever was written in the purge notes. Previously a completed purge left nothing behind but a stamped timestamp, so months later there was no answer to "who kicked this person, and why?"
- Automated notes are now **labelled by the subsystem that wrote them** — purge notes read **HR Purge log**, token-loss notes stay **HR Watchdog**. Both used to be branded Watchdog, since it was the only thing writing them.

### 🤝 New-member onboarding welcome (opt-in)

- **Automatic welcome ping** when a genuinely new person joins a tracked corp: HR queues a member-facing message and posts it to a Discord channel after a short, configurable delay (default 30 minutes) so SeAT Connector has time to assign the role that lets the newcomer see the channel. Off by default; turn it on in **Settings → Onboarding** and route it with the new **New-member onboarding welcome** webhook category.
- **@-mentions the new member** so the greeting lands as a real ping (resolved through SeAT Connector). Without Connector it still posts, naming the member in plain text instead of pinging.
- **Per-corp message template** you can edit per corporation, with a friendly built-in default. Variables: `{member}` (the newcomer), `{corp}` (corp name), and `{care}` (your new-member-care team). The default walks a first-timer through intel channels, home station, trading hub, and bookmarks, with `[bracketed]` spots for you to fill in.
- **New-member care team**: pick the Discord roles the `{care}` variable @-mentions, so your onboarding people are pinged alongside the newcomer.
- **New people only, once per account**: an existing member's alt joining does not trigger it, and a leave / rejoin blip within 30 days will not re-welcome. If the newcomer leaves during the delay window, the queued welcome is dropped.
- **Per-corp control.** The Onboarding tab now has a **corporation picker** so it shows one corp at a time instead of stacking an editor for every tracked corp, and each corp has its own **on/off switch, off by default**. The master toggle only arms the feature — turning it on greets nobody until you pick the corps, so it can never start welcoming members of a corp you did not intend. A corp left off never queues a welcome at all — which matters now that an undeliverable welcome waits rather than being dropped, so a corp nobody set up would otherwise accumulate pending welcomes for a week. Each corp also states plainly whether a webhook actually covers it, since the per-corp switch and the webhook corp scope are two different things and only one of them is visible on this tab.
- Delivered on a 5-minute cron (`hr-manager:send-onboarding-welcomes`); Slack webhooks receive a mention-stripped plain-text version.

## [1.0.0] - 2026-07-24

First release. HR Manager is two faces in one plugin: a **public recruitment funnel** prospects move through without a SeAT account (landing pages, eligibility gating, application forms, applicant assessment, SSO scope control, Discord onboarding), and a **director-side assessment console** for keeping the corp healthy (Corp Health classifier, activity tiers, wallet / mining / blueprint / FC signals, structure compliance, purge workflow). It works standalone and gets richer when Manager Core, Corp Wallet Manager, Mining Manager, Blueprint Manager, Structure Manager, or SeAT Broadcast are installed.

> Mental model: the recruitment funnel decides who gets *in*; the assessment console decides who should *stay*. They share one data spine (applications, players, tiers, history), so a pilot's whole arc lives in one place.

### 🎉 Recruitment funnel (public)

- **Public landing pages** at `/recruit/{ticker}/{slug}`, no SeAT account needed to view. Share the URL on forums, Discord, or Reddit; Open Graph meta tags make embeds render the corp pitch + hero image.
- **Four visual templates** (Classic / Showcase / Minimal / Industrial) with operator-set primary + accent colours and an optional hero image (streamed via the framework, so it works with or without `storage:link` and behind restrictive proxies). Markdown body editor for the pitch, with a small formatting toolbar.
- **Eligibility engine** gating applications before they reach you: security status min/max, total SP, character age, blacklisted past corps, whitelisted alliances, SeAT Connector requirement. Failures show the specific reason, with a manual-review escape hatch for borderline applicants.
- **Customizable form templates** with seven question types, per-corp scoping. Once a template has collected an application its questions lock; a one-click **Duplicate** makes a fresh editable copy. Each answer snapshots its question text at submit time, so historical Q&A is never rewritten.
- **Link more characters from the apply form**: the applicant sees which of their characters recruiters will review (portraits + a Main badge) and can link more alts inline via SeAT's add-character SSO, returning to the form afterwards. The form **requires** registering every character / alt (not just the main), and a **returning member** who has characters HR already knows (from the player-identity record) but has not re-authed gets a blinking red warning listing the missing ones, so they re-add everything before submitting.
- **Post-submission modes**: Discord invite, SeAT Connector hand-off (auto-roles new members on accept), custom Markdown, or a deliberate None mode, each pairable with always-visible "Next steps" notes. A mid-application "Link Discord now" button shows when Connector is installed.
- **Hydrating screen** for the post-SSO window: detects which SeAT character signals are still loading, dispatches the jobs, and polls with a per-signal status display so a fresh applicant is assessed on real data, with a manual-review escape hatch if it stalls.
- **Public applicant tracking page** at `/recruit/track/{token}`: applicants bookmark and check status without logging in. Shows status, transitions, own answers, and joined-corp outcome, and never notes / recruiter comments / internals. When the corp enables it (Settings → General), the applicant gets a **Withdraw application** button while their application is still open. The corp can optionally **ask for a withdrawal reason** — and make it required — which lands on the director-side application timeline (never echoed on the public page). When SeAT Connector is installed but the applicant hasn't linked Discord, the page also surfaces a **Link your Discord** step so they see the outstanding action before accept time.
- **Undo an accidental status change** (director): revert the last status change on an application. The mistake is *voided* (kept in the internal history, struck-through, "reverted by X: reason") but hidden from the applicant's tracking timeline, and the status is restored to what it was — so a stray "Rejected" never lingers on the applicant's page. Director-only, mandatory reason, audited; reverting an Accepted warns that it does not roll back the acceptance's side effects.
- **Stale application flag**: the applications list badges any still-open application awaiting review longer than the configurable `stale_days` window (Settings → General), so a review backlog is visible at a glance.
- **Analytics** (director): views by day, IP-hashed unique viewers, apply-click rate, conversion %, and top referrers over 7 / 30 / 90 / 180 day windows.
- Operators can override the public-page Blade via `php artisan vendor:publish --tag=hr-manager-recruit-views`.

### 🔎 Applicant assessment (recruiter intel)

- An automated **green / amber / red verdict** on every application, composing what HR already holds: **corp-hopping** (corporations joined in 12 months), **NPC-corp parking**, character age, security status, a **watchlist cross-check**, a **zKillboard** PvP summary, and skill points.
- **Progressive by granted scope**: with the optional intel scopes it also reads **implants** (an established main vs a throwaway alt), **current-corp roles** (a Director elsewhere flags amber), and **standings** (flags an applicant blue to an entity you mark hostile, from SeAT's Standings Builder or your own hostile / friendly lists, with a corp-vs-alliance precedence toggle).
- The panel separates **scope not granted** from **not synced yet** (scope present, ESI data still landing), and a **Refresh** button re-queues the ESI sync (public info / corp history / skills / implants / corp roles / contacts, the intel jobs gated on scope) so a recruiter can pull fresh numbers when apply-time hydration lags or a scope was granted late. It also shows the applicant's **current corporation** with an NPC / player-corp flag, and for a multi-character applicant a per-character breakdown (each character on the account with its corp + NPC / player badge), so a main in a player corp with an alt parked in an NPC corp reads clearly.
- Intel for the recruiter, **never a gate** (the eligibility engine stays the gate). Every threshold is operator-tunable in Settings → Assessment.

### 🔑 SSO scope profile selection

- Pick which SeAT SSO scope profile the recruitment funnel sends applicants through (Settings → SSO & Scopes), with a sufficiency verdict: **broken** (missing `publicData`), **minimal** (applications work but assessment features have no data), or **full**.
- Scopes are tiered **required** (`publicData`) / **recommended** (skills / wallet / assets / mail) / **optional intel** (clones / implants, corp roles, killmails, standings, contacts). A missing optional scope is an unlit assessment signal, never a problem. SeAT still owns the scope profiles; HR selects and verifies, and a stale choice self-heals to the SeAT default.

### 🎯 Activity tiers

- Five-tier hierarchy: L-1 Applicant / L0 Member / L1 Junior Officer / L2 Senior Officer / L3 Director. Higher number means a stricter activity expectation; Director defaults to the tightest window because corp survival depends on active directors.
- Per-tier default thresholds plus Discord role to tier mappings (corp-specific or global). A player with multiple mapped roles takes the **highest tier** for their badge but the **strictest inactivity threshold** — the fewest days across all their roles — so a Director (14d) who also holds an IT role capped at 7d is held to 7 days. Each mapping is **editable inline** (tier / override / notes) with a **Notes column** on the table, so you can adjust a mapping without deleting and re-adding it. Auto-resolution via the SeAT Connector framework; without it the tier column reads "Unmapped" and everything else still works. Tier mappings are read **live** each classification run, so adding or changing one takes effect on the next nightly pass (02:00) or immediately via **Corp Health → Run now** — no re-`init` needed. If you did `init` before mapping, `hr-manager:init --corporation="name|ticker|ID"` re-applies the assessment + classification for a single corp.

### 🩺 Corp Health assessment console (director)

- A nightly classifier (`hr-manager:classify-players`) buckets every player in every tracked corp into **Active / At Risk / Inactive / Dead Weight** from tier and last activity. An L3 player who goes quiet raises a separate **inactive-director** critical alert — fired only once they are genuinely past their tier threshold, with an operator-chosen repeat cadence (once / daily / 3 days / weekly / biweekly / monthly) for as long as they stay dark.
- Organised into lazy-loaded tabs — Overview / Composition / Economy / Structure Compliance / Membership / Recruitment / Access / Purge, plus an optional Alignment tab — each building only its own sections. The assessment views come first and the recruitment + purge workflow tabs sit at the end; the active tab is high-contrast so it's always clear which section you're on.
- **Corp composition chart**: what fraction of the roster rats / mines / trades / does PI / does industry, from a handful of bulk queries.
- **Corp-wide activity (all members)**: buckets the whole roster (registered or not) on last in-game login, using the same day bands as the Member tier, with a drill-down of flagged members.
- **Fleet-commander roster + Organizers** (Composition): active / faded / new FCs ranked by broadcasts, plus who *plans* ops, with next-op countdowns.
- Soft **Personnel Manager coherence check**: how many HR recruiters in a corp hold the in-game Personnel Manager role.
- **Access tab** (director): corp-wide **access depth** in one place — **one row per registered account, SeAT access alongside Discord access**, so a person's two access surfaces read together at a glance. SeAT shows superusers, in-game Directors, HR Director/Admin grants **and every SeAT role each account holds — detected from both direct Access Management assignments and squad membership** (squad-granted roles tagged with the squad; HR badges include permissions inherited through a squad). Discord shows **every** connector-managed role each linked member holds, operator-flagged **sensitive** roles in red and the rest neutral, with unlinked accounts flagged. Each Discord role carries its **grant source** from the connector's set-entity mapping (hover to see whether it comes via a **squad**, a **SeAT role**, corp / alliance membership, a direct grant, or public) — so the *squad → SeAT role → Discord role* resolution chain is visible; squad-tied Discord roles get a squad icon. Rows are **sorted by activity tier** (highest first), falling back to superuser → in-game Director → HR grant → the rest for accounts with no tier mapping, and **any stat badge is clickable to filter the list** — including "no Discord link" and "unregistered" gaps — and **filters stack** (click several to widen the view). **Unregistered characters** (in the corp, no SeAT account) are listed too, with blinking "No SeAT account" + "No Discord link" badges. Long rosters are **paginated** (25 / 50 / 100 / 250 / 500 per page, default 50). Cross-referenced against the classifier so **deep access sitting on a disengaged account** leads the tab as a risk call-out. The **Alignment** tab gets the same treatment — clickable Aligned / Misaligned filters and pagination. Batched reads, director-only, honest about its floor: only connector-managed Discord roles are visible to SeAT.
- **Everything groups by human.** The at-risk / inactive / dead-weight table, the **Director roster**, the Economy contributor cards, the Blueprint-engagement list and the **Recruitment access map** all fold a person's characters into one row headed by their main, with an expandable per-character breakdown — so a 30-alt human is one entry, not thirty. Names + portraits throughout (never a bare "User #id"), and the access map shows which alt actually holds the in-game Personnel Manager / Director role.
- **Account-holistic wallet weighting.** The classifier's Corp Wallet signals are judged on the *account*, not the alt — "stalled" fires only when the account's freshest contribution across all its characters is old, "negative" only when the account's *summed* net is negative. A dormant cyno / mining alt no longer drags an active, contributing main down to At Risk; a real tax-compliance collapse still nudges immediately.
- **"Active but carrying dormant alts"** — an informational flag (not a new bucket) on an otherwise-active account holding 2+ characters idle 90+ days, with a Characters roll-up (N active / idle / dormant) on the profile. Classification stays per-account, so a dormant alt never counts as its own dead weight.
- **Economy resolves per human.** Wallet Insights, top contributors and the anomaly board aggregate a person's alts into one figure; "Members with recent wallet flags" filters to *current* corp members, so an ex-member's stale flag no longer lingers on the board.

### 👤 Member + player profiles (director-tier)

- **Members** is per-character (one row per character, including unregistered alts); **Players** is per-human (one row per SeAT account, aggregating alts). Both require `hr-manager.director` because the profiles expose sensitive per-character ESI + assessment data; recruiters work from the Applications surface.
- **Character role classifier**: activity-based badges (Ratter / Mission Runner / Miner / Trader / Planetary Industrialist / Industrialist / PvPer / FC) inferred from observed activity, never guessed. PI / Industry / Trader / PvP work standalone.
- **In-game titles + roles** surfaced on every profile, with high-impact roles (Director / Personnel Manager / Accountant and similar) called out for the purge role-strip checklist.
- **Access depth on the player profile**: a **SeAT access depth** box (in-game roles/titles + this account's SeAT roles, permission depth, and critical-access flags) with a companion **Discord access depth** box that splits the account's Discord roles by an **operator-curated sensitive list** (Settings → Features → Sensitive Discord roles), highlighting anyone holding a leadership / FC / wallet role. Only connector-managed roles are visible to SeAT, so it's honest about being the floor on Discord power, not the ceiling. Both self-hide when their source isn't installed.
- **Last online** on the Members Quick Info, and the account's **Discord username** on the player header, when SeAT Connector is installed and mapped.
- **Player Identity**: a persistent human-level record independent of the SeAT user, lazy-materialized on first lookup, supporting character reassignment and identity merge (director-only).
- Three note surfaces (player / member / application) merged into one timeline.
- **Per-character token status** on the Players view: each character on the account is badged **token active / expired / missing** next to the in-corp / not-in-corp badge, so a director can spot an alt whose data has gone stale because its ESI token died. The card list deliberately includes characters whose token was revoked (not just live ones), so a token-lost alt still shows.
- **Per-character activity badge** alongside it: each character is badged **active (<30d) / idle (1–3mo) / inactive (>3mo — a dormant alt) / unknown**, with an account roll-up above the grid (N active / idle / dormant), so a director sees which alts an account actually uses at a glance.
- **The history timeline names its subject**: every event shows the specific character it's about (portrait + name), so a many-alt player's stack of per-alt wallet signals is finally distinguishable.
- **EveWho roster back-fill** (opt-in, Settings → Features): when SeAT has no Director token for a corp, the **Members** page fills the gap from EveWho's public corp list so it isn't near-empty — rows are name-only, badged **EveWho**, and de-duplicated against anyone SeAT already knew. A first view seeds the list; a daily `hr-manager:sync-external-rosters` cron does the full multi-page pull and keeps it fresh. Characters SeAT can't resolve show no View button (they have no profile). EveWho is a third-party aggregator, so the authoritative fix is still a Director token — this just fills the gap.
- **Instant profiles.** The heavy per-alt panels are cached, and an opt-in background pre-warm (`hr-manager:warm-player-profiles`, Settings → Features) pre-computes them every 30 min — rebuilding only accounts whose data actually changed — so a many-alt profile opens instantly instead of fanning out on the request. Mutable panels a director acts on (access, Discord, squads, notes) always stay live.
- **"View in SeAT" deep-links** on the per-character Members profile: one-click buttons (Sheet / Wallet / Mail / Assets / Skills) that jump straight into SeAT's own character pages in a new tab. Unlike the recruiter-access grant on applications, no temporary role is attached — the Members profile is already director-tier and SeAT's own permissions govern each page on click. The same deep-links also appear as a **Director deep link** card on the application detail (signed with the character, covering the applicant's whole account), so a director reviewing an application doesn't need a temporary grant.

### 🪦 Purge workflow

- `hr-manager:dispatch-purge-reminders` (every 12h) fires reminders at **T-7d / T-3d / T-48h / T-0** for players flagged for purge. The T-48h notification lists every in-corp character on the account so a human can strip Discord roles and queue the in-game kick before the deadline.
- No automatic **in-game kick** — ESI cannot remove a character from a corp, so a director performs the kick (the T-48h notification lists the characters). **Discord-role removal is a separate, opt-in story — see squad cleanup below.** A director-only **Mark Purge Executed** records the history event and archives the status row. Dedup on `(player_status_id, milestone)` keeps the cron safe to run repeatedly.
- **Squad memberships + cleanup**: the player profile and the purge board list the account's SeAT squads, split three ways: removable (`manual` / `hidden`), kept (on the operator's never-touch list), and `auto`. A one-button **Remove from these squads** clears only the removable ones via SeAT's own native-kick call, so the core squad observer fires and any Connector-bound Discord roles cascade off (without Connector it just clears the SeAT membership).
- **Opt-in auto squad cleanup** (Settings, Squad cleanup tab, off by default) clears a purged member's removable squads on a safety schedule so a scheduled purge never leaves stale Discord access: immediately once the member is detected as having left the corp (no cancellation risk), otherwise at a configurable **T-24h / T-12h** before the kick date, fired by the reminder cron and stamped once per purge. A **never-touch exclusions list** protects keep-in-touch squads such as Former Member or Alliance access; `auto` squads are never touched (SeAT recomputes them from filters and would re-add an eligible member). Every removal, manual or automatic, lands on the history timeline.

### 🛡️ Token-loss Watchdog (security)

When a member revokes their SeAT refresh token (delinked, or rejected by CCP after a password change or app de-authorisation, which soft-deletes it either way), HR loses visibility into them while they may still hold corp access. A 10-minute cron (`hr-manager:detect-token-loss`) turns that into a closed-loop security response. The alert always fires; everything past it is opt-in under **Settings → Features → Security Policy**, off by default.

- **Always-on alert + history**: every revocation fires the **SeAT Token Revoked** security webhook (naming the account main so an alt's revocation points at a person) and records a critical history event.
- **Configurable auto-purge trigger**: choose what escalates an account to a security purge — the account's *main* character losing its token, *any* character, or a *share* of the account's in-corp characters (25 / 50 / 75 / 100%). A single-character account always triggers, whatever the mode.
- **Director escalation**: a character holding the in-game **Director** role losing its token always triggers (it can't hide under a percentage) and fires a distinct dark-red **SECURITY BREACH: Director token revoked** alert — full corp access with zero visibility is the worst case.
- **Auto-cancel on restore**: any auto-purge whose account has re-linked enough to no longer trip the policy clears itself back to active, with a green **Resolved: SeAT token restored** alert. A director's manual purge is never auto-cancelled.
- **HR Watchdog notes**: the arc (revoked → auto-scheduled → restored) is narrated as shield-badged **HR Watchdog** notes on the player's profile, not only the history log.
- **Access reduction (squad-drop)**: after a grace window (or immediately for a director, when that override is on), the flagged member is dropped from their **manual / hidden** squads so their Connector-driven Discord roles cascade off before the kick. Auto squads and the never-touch exclusions are left alone; HR only *removes* (a dropped squad is not re-added on restore, which is why the grace window exists).
- **Accountable override**: cancelling an auto-purge by hand is director-only and requires a written reason, recorded as an override note on the player and in the history.

### 📜 History timeline

- An append-only chronological log per player across every character and corp move: corp join/leave, application lifecycle, LOA, purge milestones, tier changes, classifier transitions, and cross-plugin signals. Idempotency keys prevent double-recording on EventBus replays.
- **Actor attribution**: every entry shows who took the action — the director's name for a manual action (auto-captured from the request), `via <plugin>` for an external EventBus signal, or **HR (automated)** for cron / classifier / the opt-in auto squad cleanup.

### 🔗 Cross-plugin signals (each self-hides when its source is absent)

- **Corp Wallet Manager**: contribution + tax-compliance + wallet signals on the classifier, a Wallet Activity panel and a Wallet Audit panel on the member profile, five director Wallet Insights cards on Corp Health (untaxed-earner radar, anomaly board, lowest contributors, loyalty recognition, corp outflows), and a **Financial pulse** strip on the Corp Health Economy tab (corp wallet balance + income / expense / net + per-month trend, via CWM v3.1's `wallet.getCorpSummary`; self-hides on older CWM).
- **Mining Manager**: favourite ores + systems and corp ore-op attendance ("attended 8 of 12 ops") on member profiles.
- **Blueprint Manager**: a Blueprint Activity panel on the player profile and a Blueprint Engagement card on Corp Health, with the signal feeding the Industrialist role badge and a positive engagement modifier.
- **SeAT Broadcast**: an FC Activity profile (broadcasts led, cadence, active span) plus a planning block on the player profile, and the fleet-commander roster + Organizers on Corp Health.
- **Structure Manager**: per-structure doctrine compliance on a Corp Health tab (each Upwell structure verdicted against the alliance fit, with a slot-by-slot diff and Copy / Appraise buttons). Structure Manager owns the doctrines and the compute; HR renders the report.
- **Buyback Manager**: buyback engagement (offers) + realized contribution (completed contracts) on a Buyback panel on the player profile and a Corp Health → Economy card (ISK credited + top contributors). Valued through a **per-corp contribution policy** (Settings → Buyback Contribution): each buyback-running corp is **Direct corp / Community / Personal** with a weight, and an alt or holding corp's buyback can be **credited to your main corp** as direct support. The policy default is read from Buyback Manager's own target model. **Contributions are valued per era**: changing a policy *freezes* the contributions made so far at their current tier/weight/attribution and applies the new policy going forward — so an old model and a new model each keep their own weight and both still count (tick **Also re-value existing** to instead re-value all history, e.g. at initial setup). A recent **counted** contribution also acts as a positive engagement signal in the Corp Health classifier — it holds a borderline at-risk member at active (a `buyback_hold` badge), exactly like the blueprint-engagement and wallet-loyalty modifiers. `hr-manager:backfill-buyback` seeds history once.

### 🔌 Cross-plugin integration

- HR works **standalone**; Manager Core is `suggest`-only, with every cross-plugin call guarded by `class_exists`.
- **Publishes** (via MC's EventBus): `hr.application.*` (submitted / accepted / rejected / withdrawn / status_changed / joined_corp), `hr.player.*` (the flagged / recovered / milestone / director ladder), and `hr.purge.*` (reminders + executed).
- **Subscribes to**: `mining.*` (Mining Manager), `member.contribution.*` + `member.tax.compliance_dropped` + `wallet.unusual_recipient_detected` (Corp Wallet Manager), `blueprint.request.*` (Blueprint Manager), `pings.broadcast.sent` + `pings.formup.scheduled` (SeAT Broadcast), and `buyback.offer.published` + `buyback.contract.completed` (Buyback Manager).
- **Exposes capabilities**: `hr.getAssessment(characterId, callerCorpId)` and `hr.getApplicationStatus(characterId, callerCorpId)`, both corp-scoped to prevent cross-corp leaks. Consumes Structure Manager's `compliance.getForCorporation` and Blueprint Manager's stat capabilities through MC.

### 🎮 SeAT Connector (Discord) — deep integration

HR reads the **warlof/seat-connector** framework directly (no hard dependency — everything below self-hides when it isn't installed), and understands its real schema end to end:

- **Discord identity**: resolves each account's Discord **username** and **effective roles** from the connector — the username shows on the player header + member Quick Info, and a muted "Not on Discord" chip marks linked-framework-but-unlinked accounts so the gap is visible.
- **True role resolution**: a user's effective Discord roles are computed the way the connector's own driver grants them — the **union of every set (Discord role) granted to an entity the account matches**: the user directly, their characters' **corporation** / **alliance**, their **SeAT ACL roles**, their **squads**, or **public** sets (from the polymorphic `seat_connector_set_entity` pivot). No more guessing from a single table.
- **Grant-source tracing** (Corp Health → Access): every Discord role names **why** the account has it — via a **squad**, a **SeAT role**, corp / alliance membership, a direct grant, or public — so the full **SeAT squad → SeAT role → Discord role** chain is visible in one place. Pairs with SeAT-role detection that distinguishes **squad-granted** (SeAT mirrors squad roles into `role_user`, so squad wins) from **directly-assigned** access.
- **Discord access depth**: an operator-curated **sensitive Discord roles** list (Settings → Features) flags leadership / FC / wallet roles in red on the player profile and the Access tab, and the tab cross-references them against the classifier to surface **sensitive Discord access sitting on a dormant account**.
- **Activity tiers**: maps **Discord roles → activity tiers** for the classifier (highest tier + strictest inactivity threshold when a member holds several), auto-resolved through the connector.
- **Recruitment**: an optional per-applicant Connector-view grant so the "Link Discord" button works during application, plus a post-submission **Connector handoff** that auto-roles accepted members (link auto-derived from your SeAT address).
- **Purge cleanup**: clearing a purged member's removable squads uses SeAT's native kick, so **Connector-bound Discord roles cascade off** exactly as a manual kick would.

### 🔔 Notifications & routing

- **Every alert deep-links to its subject.** Discord embeds get a clickable title plus an explicit *Open in HR Manager* link (Slack gets a linked line): application alerts open that application, player-level alerts (inactive director / dead weight / purge reminders / status changes / token revoked) open the player profile, per-character alerts (member joined / left / joined-without-application / unregistered / wallet signals / watchlist / intel) open that character's profile, and the token-coverage digest opens Corp Health. Links are absolute (built from your SeAT `APP_URL`).

- **Consolidated Notifications console** (Settings → Notifications): every notification type in one place, grouped by area (Applications / Membership changes / Security / Corp health / Wallet & tax / Purge & tokens), each with a **master on/off** that turns the type on or off on *every* channel — a global gate on top of the per-webhook category toggles. **Watchlist Detection** and **Intel Match** get their own dedicated switches here; previously they rode the inactive-director / compliance categories and couldn't be silenced on their own. The recurring wallet-alert cadence lives here beside its types, and the membership types carry the ⚡ fast-poll badge. Every type defaults on, so an install that never opens the tab behaves exactly as before.
- Discord + Slack webhooks, editable inline, each row showing the categories it fires and an Enabled toggle. Categories cover the application lifecycle, a **flagged-applicant** security alert (a new application registered a blacklisted / intel-flagged character), classifier flags (inactive-director / dead-weight), purge reminders, **four separately-routable player-status categories** — *marked on LOA* / *marked for purge* / *marked for purge → notify the player* / *status cleared* — so the role-pinged "marked for purge" alert can go to a director channel while a separate **notify-the-player** category @-mentions the flagged player directly (via SeAT Connector, once they've linked Discord) in a member-facing channel, SeAT token revocations (a dedicated security category, naming the account main so an alt's revocation points at a person), an opt-in weekly token-coverage digest, and **corp membership changes** — a member joined (naming the account main; an alt of a current member is called out as such), a member left, a **joined-without-a-valid-application** security flag for newcomers who bypassed recruitment, and a **joined-while-unregistered** flag for a character with no SeAT account at all (no token, no visibility). The 30-minute roster diff is the reliable detector; with **Manager Core** installed, joins (`CorpAppAcceptMsg`) and *voluntary* leaves (`CharLeftCorpMsg`) are also picked up **~2 minutes** from the director ESI notification feed — kicks send no EVE notification, so those stay on the diff, which dedups the fast path so nothing fires twice. Every change is also logged in-app on the director-only **Corp Health → Membership** tab: a recent joins / leaves history, a **review queue** of unreviewed no-application flags a director acknowledges (the nav tab carries a red unreviewed count), and a **Pending registration** list of current members not yet in SeAT — which **auto-clears** the moment a character registers (as their own main, or as an alt of any account).
- **Wallet-alert cadence + fast-poll badge** (Settings → Webhooks): the recurring wallet signals (tax compliance dropped / contributions stalled) — which Corp Wallet Manager re-reports every sync cycle — alert **once per episode by default** instead of every cycle, with an operator option to re-remind every 12h / 24h / 3 days / 7 days while the condition persists (a fresh alert always fires once it recovers and reappears; a per-character throttle in `wallet_alert_state` drives it). The four membership categories carry a **⚡ fast-poll badge** showing whether Manager Core's fast path (~2 min) is live; without it they still fire from the 30-minute scan.
- Discord role-mention picker with an AJAX-lazy-loaded, cached, multi-source role list (Broadcast / Connector / legacy warlof), per-source colour badges, and search.
- **Notification Routing Map** (Settings): a read-only view of which webhooks fire for each category and which role each pings. The per-webhook category toggles are grouped into labelled boxes (Applications / Security / Corp health, retention & purge / Corp membership / Wallet & tax) so a long list reads by concern.
- HTTPS-only webhook URLs with an end-anchored host allowlist (`discord.com` / `hooks.slack.com` / `slack.com`), no IP literals, a port 443 lock, and a 2-retry policy with backoff.

### 🛡️ Recruiter + applicant access (opt-in)

- **Temporary recruiter access**: when a recruiter joins an application's handler list, HR attaches a SeAT role granting view access to that applicant's character data in SeAT's own UI, scoped strictly to the applicant's whole account (main + alts, resolved live), auto-revoked on leave / close / expiry, namespace-isolated to `hr-mgr:apply:*`. The panel renders **one deep-link button per granted permission** — pick the permission set in Settings → Recruiter Access and the buttons track it exactly, from Sheet / Wallet / Mail through to every SeAT character page (Market, Industry, Killmails, PI, …). A one-click **Grant access now**, a **Re-sync characters** refresh (picks up a newly-registered alt or a changed permission set on an existing grant), and a retroactive grant on enable cover handlers who joined earlier.
- **Applicant Discord-link access**: optionally mints the Connector view permission for an applicant on submit (a temporary `hr-mgr:connector:*` role) so the "Link Discord" button works, held until they join the corp then revoked. HR never assigns Discord roles, only the page-view permission; the Connector owns roles.

### 🗂️ Activity log (director, opt-in)

- A director-only **Activity Log** page (sidebar → Activity Log) recording who did — and viewed — what inside HR Manager, so a corp has an accountable trail. **Opt-in**: off until enabled in Settings → Features; nothing is recorded before then.
- **View tracking**: every internal page a recruiter or director opens is logged with actor, timestamp and target — which application, player, member, dossier or intel record they looked at, and which Corp Health corp / tab. Captured by one middleware on the whole `/hr-manager` route group, so there are no per-page hooks to miss.
- **Every action, captured**: the same middleware logs *every* successful mutating request — add / edit / delete across applications, players, members, notes, watchlist, intel, templates, recruitment pages, webhooks, tiers and settings — so the trail is complete, not a hand-picked subset. Only genuinely-failed requests (validation errors, denied) are skipped. The high-value actions add richer detail on top (below); anything else lands under a **Management** category with a clear summary.
- **Privilege changes**: recruiter data-access and applicant Connector-link grants + revokes, each with the subject, the permission set, the expiry, and — on revoke — **why** it was lost (manual / application closed / expired).
- **Security actions**: adding or clearing a **blacklist / whitelist** entry (naming the character, severity and reason) and adding or deleting an **intel note** are recorded under the Security category — the delete rows snapshot the character before it's gone. A HIGH-severity blacklist match consciously **overridden** to accept is logged with the written justification.
- **Decisions**: every application status change (the full recruitment process), snapshotting the applicant name so the row survives a later purge, plus every player-lifecycle action (LOA / mark-for-purge / clear status / merge / reassign) named to the player.
- **Notifications**: records the action-driven notifications that go out (status-change and blacklist-override), attributed to the acting user.
- **Filter + export**: filter by category (View / Privilege / Decision / Security / Notification / Management / System), action, actor, date range, or free-text search; export the current filter to CSV. Colour-coded categories, deep links back to the referenced record, and a daily-rotating IP hash (traceable within a day, never stored raw).
- **Retention**: entries are append-only and pruned after 180 days by a daily job (`hr-manager:prune-audit-log`), which runs even when the feature is off so a disabled log still drains.

### 🔭 Watchlist + intel

- **Watchlist** (blacklist + whitelist) with alliance scope, an immediate and scheduled match check, alt-aware application warnings, and an audit trail on clear. Visible to recruiters, managed by directors. The full **lifecycle is preserved on the player timeline** — added, application-hit, and cleared events (each with who + when + reason) stay on the dossier + player profile even after the entry drops off the active list. Clearing a character whose **account has several listed alts** prompts *clear only this one* vs *clear all N on this account*, so wiping a spy's whole footprint is one action.
- **Applicant screening on submit**: every new application is checked against the blacklist + intel across the *whole applying account* (main + registered alts, resolved via shared token ownership). A hit fires a **Flagged applicant** security notification — naming the applicant's main, the flagged character, and the reason — and records the discovered link on the account's history timeline. With the opt-in **auto-flag** setting (Settings → General, off by default), HR also blacklists the account's other characters (clearly marked auto-flagged, high severity) so a later corp/alliance scan catches every alt. Closes the loop on a spy who registers a known-bad alt under a clean main. Auto-flagged entries are attributed to **HR Counter-Intelligence** (with a bot icon) rather than a meaningless *User #0*.
- **Intel Database** for long-memory per-character intel with per-corp visibility tiers and scope-corp heads-up alerts (director viewing by default; recruiter viewing is an opt-in setting).
- **Character dossier** (`/watchlist/character/{id}`): one page gathering everything HR holds on a character — the full, untruncated watchlist reasons (active *and* cleared), every intel note the viewer is allowed to see, and the director-only history timeline. Reached from the watchlist table (the character name, or an *open dossier* link on any clipped reason) and the intel page. Visibility is honoured per section: watchlist entries are scope-filtered, the intel section self-filters to what the viewer may see (empty *and* hidden for a recruiter without intel access, so nothing hidden leaks), and history is director-only.
- Corp-join detection no longer double-fires: a blacklisted character in one of *your own* corps raises a single corp ALERT instead of that plus a redundant alliance WARNING (the alliance warning stays for chars in the *other* corps of your alliance, which is what it's for).

### 🩺 Diagnostic dashboard

- Admin-only at `/hr-manager/diagnostic` (deliberately not in the sidebar): eight tabs (Health Checks, Master Test, System Validation, Ecosystem Map, Settings Health, Data Integrity, Notification Test, Application Trace), each with a what / when / heads-up intro. **Master Test** runs every check group at once — health, validation, settings and integrity — for one combined OK/WARN/FAIL verdict. **System Validation** lists consumed capabilities, owned subscriptions, published-topic registration, and a Suite-plugins-detected panel. **Ecosystem Map** shows the data HR exchanges with each sibling plugin (what it receives, what it publishes, and which HR screens that feeds) annotated with live installed status. **Application Trace** walks one application through template, answers, recruiters, and status history with a chronological timeline.

### 🛡️ Security + correctness

- **Data-level corporation scoping**: every recruiter / director query is filtered to allowed corps; admins see all. The `hr.getAssessment` capability rejects callers whose corp does not match the target, and direct URL guessing is blocked.
- **Private notes** are visible only to their author, enforced at query-scope level: not even directors or admins can read another user's private notes.
- The application state machine gates the accept / reject decision to the **Personnel Manager** tier (`hr-manager.personnel`, granted alongside Recruiter to mirror EVE's in-game recruitment role) or Director / Admin above it, with transactional, lock-protected transitions. Corp Health flags the coherence mismatch when someone holds that HR authority but not the in-game Personnel Manager role needed to complete the invite (or vice-versa).
- Discord role-id validation, and HTTPS-only webhook validation with an end-anchored host check.
- **Token-loss detection**: a 10-minute cron (`hr-manager:detect-token-loss`) watches SeAT for tracked members whose refresh token has gone — delinked, or rejected by CCP after a password change / app de-authorization (SeAT soft-deletes the token either way). It fires the dedicated **SeAT Token Revoked** webhook category, records a critical history event, and can optionally auto-schedule a security purge at T+N hours. Catches passive token death, not just deliberate delinks.
- **Member token + scope compliance**: pick a SeAT SSO scope profile as the corp requirement (Settings → SSO & Scopes → Member token requirement) and HR measures every member token against it. Each member is classified **Token OK / Missing scopes / Token lost / Never linked** — surfaced as a badge on the Members roster (the insufficient ones name the exact scopes they lack), a **Token & scope coverage** card on Corp Health (counts + coverage bar + lost-this-week + drill-down lists), and an opt-in weekly **token-coverage digest** to a webhook (`hr-manager:token-coverage-digest`). Leave the profile as None to check token existence only. Pure read of `refresh_tokens.scopes` + the global `sso_scopes` profiles; no ESI calls, no changes to SeAT.

### 🗄️ Schema

All tables carry the `hr_manager_` prefix and are created by the bundled migrations, which auto-run on boot. Major groups:

| Group | Tables |
|---|---|
| Configuration | `settings`, `webhook_configurations`, `wallet_alert_state` (recurring-wallet-alert throttle) |
| Form definition | `form_templates`, `form_template_questions` |
| Applications | `applications`, `application_answers`, `application_status_history`, `application_handlers` |
| Notes | `notes` (polymorphic: application / member / player) |
| Assessment | `member_assessments`, `fc_activity` |
| Activity tiers | `role_tier_mappings` |
| Player state | `player_status`, `player_classifications`, `member_history_events`, `player_identities` |
| Purge | `purge_reminders` |
| Watchlist + intel | `watchlist`, `intel_notes` |
| Access grants | `recruiter_access_grants`, `applicant_connector_grants` |
| Activity log | `audit_log` (opt-in director activity trail, 180-day retention) |
| Recruitment | `recruitment_landings`, `recruitment_views` |
| Buyback contribution | `buyback_activity`, `buyback_policies` |
| Corp membership | `corp_members` (roster snapshot), `membership_events` (join / leave log + review queue) |

### ⏱️ Scheduled jobs + commands

Auto-registered via the schedule seeder:

| Command | Purpose |
|---|---|
| `hr-manager:classify-players` | Nightly Corp Health classification across every active player |
| `hr-manager:cache-assessments` | Refresh the cached cross-plugin assessment signals |
| `hr-manager:dispatch-purge-reminders` | Fire the T-7 / T-3 / T-48 / T-0 purge reminders |
| `hr-manager:detect-corp-joins` | Detect accepted applicants who actually joined the corp |
| `hr-manager:detect-membership-changes` | Diff the corp roster for joins / leaves and notify (forward-only; first run seeds silently) |
| `hr-manager:scan-watchlist` | Scheduled blacklist match check + intel scope-corp pass |
| `hr-manager:sweep-access-grants` | Revoke expired recruiter + applicant access grants |
| `hr-manager:detect-token-loss` | Surface members whose ESI token has lapsed |
| `hr-manager:cleanup` | Permanently delete long-soft-deleted applications + orphan notes |
| `hr-manager:token-coverage-digest` | Weekly opt-in token + scope coverage summary per corp to subscribing webhooks |
| `hr-manager:prune-audit-log` | Daily prune of activity-log entries past the 180-day retention window (opt-in feature) |
| `hr-manager:warm-player-profiles` | Every 30 min: pre-compute player-profile panels for instant loads; skips unchanged accounts, self-limits with a lock + budget + cursor (opt-in; no-ops when off) |
| `hr-manager:sync-external-rosters` | Daily full refresh of the EveWho member rosters for corps that use the back-fill (opt-in; no-ops when off) |

Plus three manual (not scheduled) commands:

- **`hr-manager:init`** — guided first-run setup. A readiness check (required vs optional prerequisites — migrations, SeAT synced data, Manager Core + detected suite plugins, recruitment SSO profile, webhooks) that points at the setup steps, then a sequenced load (`backfill-buyback` when BB is present → `cache-assessments` → `classify-players` → `detect-corp-joins`) that populates every dashboard at once instead of waiting for the nightly crons. It deliberately skips the notification passes (token loss / watchlist), so running it before wiring webhooks gives a quiet first load. `--check` runs the readiness pass only; `--force` skips the confirmation prompt.
- **`hr-manager:backfill-buyback`** — a one-time seed of historical Buyback Manager offers + completed contracts (live data flows via the EventBus thereafter). `--dry-run` counts what would be seeded without writing.
- **`hr-manager:diagnose`** — the headless CLI counterpart of the diagnostic dashboard, for a quick health check from the shell.

### 🔧 Install

**SeAT Docker** (recommended): add `mattfalahe/hr-manager` to the `SEAT_PLUGINS` list in your seat-docker `.env`, then restart the stack so the entrypoint installs it. (Do not `composer require` inside the running container; that change is lost on the next rebuild.)

```bash
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml down
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml up -d
```

**Bare-metal**: `composer require mattfalahe/hr-manager` then `php artisan migrate`.

After install:

1. Assign permissions via SeAT's **Access Management** (`hr-manager.view` / `.recruiter` / `.personnel` / `.director` / `.admin`). `.personnel` (Personnel Manager) is granted *alongside* `.recruiter` to let a senior recruiter accept/reject applications without the full Director role.
2. **Templates → Create**: build at least one form template, mark it Active, scope it to your corp.
3. **Recruitment Pages → Create**: create a landing, pick a visual template, set eligibility, bind your form template, publish. The public URL goes live at `/recruit/{ticker}/{slug}`.
4. **Settings → Activity Tiers** (optional): map Discord roles to tiers and set per-tier inactivity thresholds. Auto-resolution needs the SeAT Connector framework — skip this step if you don't use Connector (set tiers manually, or leave the L0 Member default).
5. **Settings → Webhooks**: wire Discord/Slack channels and pick which categories fire to each.
6. **Settings → Features** (optional): turn on **background profile pre-warm** for instant profile loads, and — for corps you don't hold a Director token for — the **EveWho roster back-fill**. Both are off by default and do background work only when enabled.

> Reminder: HR reads SeAT's synced corp data, so a **Director ESI token** must be present in SeAT (your install almost certainly already has one). Without it the Members roster is sparse and login signals are unavailable.

### 📊 Honest limitations

- **Tier auto-resolution** requires the SeAT Connector framework (`warlof/seat-connector` + a Discord driver). Without it the tier column reads "Unmapped" and tiers are set manually; everything else still works.
- **Showcase + Industrial public templates** currently render the Classic layout. Full visual differentiation lands in a later minor release.
- **No automatic in-game kick, by design.** ESI cannot remove a character from a corp, so the T-48h notification lists the characters and a director performs the kick. **Discord-role removal is opt-in, not on by default:** HR never touches Discord directly, but if your SeAT Connector binds Discord roles to SeAT squads and you turn on auto squad cleanup (Settings → Squad cleanup), those roles cascade off automatically when HR purges the removable (`manual` / `hidden`) squads — at the timing you choose: immediately once the member is detected as having left the corp, or **T-24h / T-12h** before the kick date. Leave auto cleanup off and squad removal (with its Discord cascade) stays a one-button manual action on the purge board.
- **Assessment depth follows the granted SSO scopes.** If your recruitment profile requests only `publicData`, the wallet / skills / clones / standings signals stay dark until the profile carries those scopes. Settings → SSO & Scopes shows exactly which are present.
- **EveWho roster back-fill is a secondary source, opt-in.** For a corp with no Director token it fills the Members list from EveWho's public aggregator — which can list departed members, miss very recent joins, and returns name-only rows (no assessment, and no profile page to open). The authoritative roster still needs a Director character token with `read_corporation_membership`; the back-fill only bridges the gap until then.
