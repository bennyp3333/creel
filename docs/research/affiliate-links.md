# Affiliate links: what must a site that shows them do?

Research for the ticket "Affiliate links: what must a site that shows them do?" (#22). Researched 2026-12-11 against the FTC's Endorsement Guides (16 CFR Part 255) and its endorsement FAQ, the Amazon Associates Operating Agreement, Program Policies and help pages, impact.com's Master Program Agreement, and Google Search Central's link and spam guidance. Every source was checked on 2026-12-11. Where a page carries its own date, the Sources list gives it.

Bass Pro Shops' own pages refuse automated reading (HTTP 403), so the Bass Pro facts below come from search-engine excerpts of those pages and from impact.com's own pages. Each such fact is marked **unverified**. Bass Pro's programme rules sit in a contract that is only shown after applying, so they could not be read at all.

This is research, not a decision. The later "Affiliate disclosure" decision settles the design with the owner. This is not legal advice either. It reports what the regulator and the programmes publish.

## Answer

**Bottom line.** A US site that shows affiliate shop links must tell visitors, **right next to the links**, that it earns money from them. One notice on a separate page or in the footer is not enough under the FTC's guidance. Amazon also requires one fixed sentence somewhere prominent on the site. Google wants affiliate links marked `rel="sponsored"` (or `nofollow`). None of the programmes requires or forbids that attribute. Amazon forbids showing its prices or copying its product images unless they come through its API. The owner's own photos avoid that problem.

In plain terms, a page with affiliate shop links needs:

1. **A label on or right beside each affiliate link**, such as "(paid link)". The FTC says "paid link" right next to an affiliate link "should be an adequate disclosure" ([FTC FAQ][ftc-faq]). Amazon lists "(paid link)" as an example too ([Amazon help: identifying yourself][amz-help-disclose]).
2. **A short plain sentence near the list of links**, such as "I earn a commission if you buy through links marked (paid link)." The FTC's own example is "I get commissions for purchases made through links in this post" ([FTC FAQ][ftc-faq]).
3. **If any link is an Amazon link: the sentence "As an Amazon Associate I earn from qualifying purchases."**, stated "clearly and prominently" on the site ([Amazon Operating Agreement §5][amz-oa]).
4. **`rel="sponsored"` on each affiliate link** in the HTML ([Google: qualify outbound links][g-qualify]).
5. **No copied Amazon prices, star ratings or product images** ([Amazon Program Policies][amz-policies]). Using the owner's own gear photos is fine (see section 5).
6. **The link pasted exactly as the programme gave it**, with no redirect, cloaking or shortener that hides where it goes ([Amazon Program Policies][amz-policies], [impact.com Master Program Agreement §4.2][impact-mpa]).

**Recommended split: what creel handles and what stays with the site owner**

| creel handles (code) | The site owner handles (not code) |
|---|---|
| A per-link **"affiliate (paid) link"** flag on each shop link. | Joining Amazon Associates and the Bass Pro Shops programme and accepting their terms. |
| A visible **per-link label** (default "(paid link)", editable in settings) printed right after every flagged link, wherever shop links appear. | Creating the affiliate links in each programme's own tools and pasting them in. Their IDs live only inside those URLs. |
| A **disclosure sentence** (editable setting, with a plain default) printed directly above every shop-links list that contains a flagged link, on the public gear page and on catch pages. | Choosing the final disclosure wording, and adding any programme statement (for example Amazon's sentence) in the setting. |
| An optional **"programme statements" setting** (empty by default) shown with that disclosure, with Amazon's required sentence offered as an example in the setting's help text. | Listing the site in the Amazon Associates account, and making the three qualifying sales Amazon needs in the first 180 days. |
| **`rel="sponsored"`** on flagged links. No `noreferrer`, no redirect layer and no rewriting of the URL. | Following each programme's rules elsewhere: no Amazon links in email newsletters, PDFs or print, for example. |
| **No price field** and **no remote product images** on shop links in release 1. Gear photos are the owner's uploads. | Taking and uploading their own gear photos rather than copying a shop's images. |
| **No hardcoded IDs, tags or real affiliate URLs** anywhere in the plugin, its defaults, demo data or tests. Examples use `example.com`. | Keeping the wording honest: only saying "at no extra cost to you" and the like if it is true. |

The rest of this file gives the evidence.

---

## 1. The FTC: what a US site must disclose

### 1.1 Why gear and catch pages count

- **The rule.** The FTC's Endorsement Guides were revised in 2023 (88 FR 48092, published 2023-07-26) ([Federal Register notice][fr-2023]). They say that when there is a connection between the endorser and the seller "that might materially affect the weight or credibility of the endorsement," and the audience doesn't expect it, "such connection must be disclosed clearly and conspicuously" (16 CFR 255.5(a), [CFR text][cfr-255]). Material connections include "monetary payment" (same section).
- **Affiliate links are the textbook case.** The Guides' own example is a blog that reviews coffee makers and "includes affiliate links to websites on which consumers can buy these products." The blogger earns "a portion of the sale," so "the reviews should clearly and conspicuously disclose the compensation" (16 CFR 255.5, Example 11, [CFR text][cfr-255]). A review site paid "for affiliate link referrals" is told the same: "it should clearly and conspicuously disclose that it receives such payments" (16 CFR 255.4, Example 3(i)).
- **Why creel's pages are endorsements.** An endorsement is a promotional message "that consumers are likely to believe reflects the opinions, beliefs, findings, or experiences" of someone other than the seller (16 CFR 255.0(b)). A public gear page ("what I fish with") and a catch page ("caught on this rod and bait") show the owner's own experience with the product. A commission on those shop links is a material connection.
- **When no disclosure is needed.** If the links are only "a convenience to my readers" and the site isn't paid, "there isn't any connection you need to disclose" ([FTC FAQ][ftc-faq]). So plain, unpaid shop links need no label. That's why creel should flag affiliate links one by one rather than label every shop link.

### 1.2 What "clear and conspicuous" means online

- A disclosure must be "difficult to miss (i.e., easily noticeable)" and "easily understandable by ordinary consumers." "In any communication using an interactive electronic medium, such as social media or the internet, the disclosure should be unavoidable" (16 CFR 255.0(f), [CFR text][cfr-255]).
- Hiding it behind a click fails. The Guides give the example of a disclosure that shows only after clicking a link labelled "more": it "is not unavoidable and thus is not clear and conspicuous" (16 CFR 255.0, Example 9(ii)).
- A button or link labelled "DISCLOSURE" or "LEGAL" is not enough: "A hyperlinked disclosure like that is easily avoidable" ([FTC FAQ][ftc-faq]).

### 1.3 Wording

The FTC doesn't prescribe exact words. From its FAQ ([FTC FAQ][ftc-faq]):

| Wording | FTC's view |
|---|---|
| "I get commissions for purchases made through links in this post" | Given as an example of a good disclosure. |
| "(paid link)" right next to the link | "should be an adequate disclosure of the nature of the link." |
| "affiliate link" alone | Consumers "might not understand" that it means the site is paid. Not enough on its own. |
| A "buy now" button | "would not be adequate." |
| "commissionable link" | "probably not a clear disclosure." |

The influencer guide adds: use "simple and clear language", avoid vague terms, and write the disclosure "in the same language as the endorsement itself" ([FTC: Disclosures 101][ftc-101]).

### 1.4 Placement: next to the links, on every page that has them

- **Close to the recommendation.** "The closer the disclosure is to your recommendation, the better." If the disclosure and the link are separated, "readers may not make the connection" ([FTC FAQ][ftc-faq]).
- **Not at the very top or bottom.** "Readers might overlook a disclosure at the very top of the page," and "Consumers may miss a disclosure at the bottom of a blog or page" ([FTC FAQ][ftc-faq]). A footer-only notice is therefore weak.
- **A site-wide notice is not enough.** "A single disclosure on your home page won't be sufficient because people visiting your site might read individual reviews" without seeing it ([FTC FAQ][ftc-faq]). The influencer guide says disclosures "are likely to be missed if they appear only on an ABOUT ME or profile page" ([FTC: Disclosures 101][ftc-101]).
- **Each new endorsement.** "Each new endorsement made without a disclosure could be deceptive because viewers might not have seen the prior posts" ([FTC FAQ][ftc-faq]). For creel, every catch page that shows affiliate shop links needs its own disclosure.

A site-wide disclosure page (for example "How this site makes money") is still useful as extra detail. It just can't replace the notice next to the links.

## 2. Amazon Associates

### 2.1 The required statement

The Operating Agreement (updated 2025-10-15) says: "You must clearly and prominently state the following, or any substantially similar statement previously allowed under this Agreement, on your Site or any other location where Amazon may authorize your display or other use of Program Content: 'As an Amazon Associate I earn from qualifying purchases.'" ([Amazon Operating Agreement §5][amz-oa]).

- **Where.** "On your Site." The agreement doesn't name a spot. The help page says it must appear clearly and conspicuously on the site, in a position visitors will notice ([Amazon help: identifying yourself][amz-help-disclose]). Neither says it must sit on every page. Showing it next to the links, on every page that has Amazon links, meets both Amazon's rule and the FTC's guidance.
- **No other public statements.** Apart from that disclosure and what the law requires, Associates may not make public statements about the agreement, must not "misrepresent or embellish our relationship," and must not imply that Amazon sponsors or endorses them ([Amazon Operating Agreement §5][amz-oa]).

### 2.2 A disclosure with each link, too

Amazon's help page says Associates must (1) include a legally compliant disclosure with each link and (2) identify themselves as an Amazon Associate on the site. It gives "(paid link)", "#ad" and "#CommissionsEarned" as examples, placed near the link or product review where customers will notice it, and it points to the FTC's guides ([Amazon help: identifying yourself][amz-help-disclose]). This is the same thing the FTC asks for, so one per-link label serves both.

### 2.3 Joining and keeping the account

- **Original, public content.** "Your Site(s) must contain original content and be publicly available via the website address provided in the application," and "You must identify your Site(s) in your application" ([Amazon Program Policies, Participation Requirements §1][amz-policies]). The help page adds that sites need "robust original content (even when advertising is removed)", "a good rule of thumb is at least 10 posts", and that sites must be public, not "behind a paywall" ([Amazon help: application review][amz-help-review]).
- **Three sales in 180 days.** Amazon reviews the application only after it has "driven qualified sales", and requires "at least three within the first 180 days" ([Amazon help: application review][amz-help-review]). Personal orders don't count.
- **Keep the site list current.** "Please also remember to keep your Site list updated so that we are reviewing the right traffic sources" ([Amazon help: application review][amz-help-review]). If the owner's journal is a new domain, it must be added to the account.

### 2.4 Link format, redirects and shorteners

- **Use Amazon's tagged links.** "The links must properly use the special 'tagged' link formats we provide" ([Amazon Operating Agreement §1][amz-oa]). The tag (the Associate ID) is inside the URL the owner copies from Amazon. creel only stores and prints that URL.
- **No hiding the site the click came from.** "You will not cloak, hide, spoof, or otherwise obscure the URL of your Site containing Special Links (including by use of Redirecting Links) … such that we cannot reasonably determine the site or application from which a customer clicks through" ([Amazon Program Policies, Participation Requirements §6(v)][amz-policies]).
- **Redirects lose the commission.** A purchase is disqualified if the customer arrived "by a link that sends users indirectly to an Amazon Site via an intermediate site, without requiring the customer to click on a link or take some other affirmative action on that intermediate site" ([Amazon Program Policies, Commission Income Statement §2(e)][amz-policies]). A "pretty link" plugin's `/go/…` redirect is close enough to this that creel should not offer one.
- **No misleading shorteners.** "You will not use a link shortening service, button, hyperlink or other ad placement in a manner that makes it unclear that you are linking to an Amazon Site" ([Amazon Program Policies, Participation Requirements §6(w)][amz-policies]). A shop link labelled "Amazon" pointing at Amazon's own short link is clear.
- **Attributes.** None of the Amazon documents read mentions `rel`, `nofollow` or `sponsored`, so `rel="sponsored"` is neither required nor forbidden by Amazon.
- **`noreferrer` (inference).** Amazon needs to "reasonably determine the site" a click came from (§6(v) above). `rel="noreferrer"` tells the browser not to send the page address with the click, so leaving it off affiliate links is the safe choice. No Amazon document names `noreferrer`. This is a reading of §6(v), not a quoted rule.

### 2.5 Images, prices and reviews

- **Prices.** "Your Site may only show prices and availability if: (a) we serve the link in which that price and availability data are displayed, or (b) you obtain Product pricing and availability data via Creators API or PA API and you comply with the requirements regarding use of Creators API or PA API in the License" ([Amazon Program Policies, Participation Requirements §2(b)][amz-policies]). API prices also need a date/time stamp and the disclaimer "Product prices and availability are accurate as of the date/time indicated and are subject to change" (Associates Program IP License §2(i), same page). **So the owner must not type Amazon prices into creel.**
- **Product images.** "You will not store or cache Product Advertising Content consisting of an image," though a link to one may be stored for up to 24 hours (IP License §2(h), [Amazon Program Policies][amz-policies]). Program Content may not be altered beyond resizing (Participation Requirements §6(a)). **So copying Amazon's product photos into the media library is out.**
- **Star ratings and reviews.** "You will not display or otherwise use any of our customer reviews or star ratings" unless they come through Creators API or PA API (Participation Requirements §6(t)).
- **The owner's own photos.** Amazon's rules cover only Amazon's Program Content. Nothing in them limits the owner's own photographs of gear they bought, and original content is exactly what Amazon asks for ([Amazon Program Policies, Participation Requirements §1][amz-policies]).

### 2.6 Where Amazon links may not go

- **Email and messages** only if the recipients asked for them: Special Links are allowed "in emails, SMS and direct messaging from your social media Sites" only for solicited messages ([Amazon Program Policies, Participation Requirements §4][amz-policies]).
- **Nothing offline.** "You will not engage in any Promotional Activities in any offline manner," including "any printed material, ebook, mailing" (same section). If creel ever exports a printable catch report or PDF, Amazon links should be left out of it.
- **No client-side software** such as browser extensions, except Approved Mobile Applications (Participation Requirements §5).
- **No paid ads pointing at Amazon.** The April 2026 update disqualifies purchases referred through paid or boosted ads that link to Amazon, with limited exceptions ([Amazon: what's changed][amz-compare]).

## 3. Bass Pro Shops

### 3.1 Network and joining

- **Network: impact.com (partly verified).** Bass Pro's help centre says "Yes, we do" offer an affiliate programme and links to its affiliate page ([Bass Pro help][bps-help]). That page (`basspro.com/shop/en/affiliate-program`) returned HTTP 403 to automated reading. Search-engine excerpts of it show the programme is free to join, pays "up to 5%" commission, uses cookies lasting "up to 14 days", has an "Apply Now" button, and gives a contact address at an outside affiliate-management agency (**unverified**; [Bass Pro affiliate page][bps-affiliate]). The sign-up page is hosted on impact.com (`app.impact.com/campaign-promo-signup/Bass-Pro-Shops.brand`, reached via search; it redirect-looped when fetched). impact.com's own agency directory lists that agency, All Inclusive Marketing, with "Bass Pro Shops / Cabela's" as a client ([impact.com agency directory][impact-aim]).
- **Third-party directories disagree on the details.** They give commissions from about 1% (firearms) to about 5.6%, and cookie windows from 7 to 30 days. Those aren't primary sources, so this file doesn't rely on them. The current numbers appear in the offer on impact.com.
- **Canada is a separate programme.** The old Cabela's Canada affiliate page now redirects to `basspro.ca/b/affiliate-program`, which also refused automated reading. Directories say it runs on another network (**unverified**). Only relevant if the owner wants Canadian visitors to earn.

### 3.2 What could not be verified

The rules that matter most for creel live in Bass Pro's programme contract on impact.com, which partners see when they apply or receive a proposal. impact.com's help centre tells partners to "Carefully review a contract proposal before accepting the terms" and to read their contracts later under "View And Manage Contract" ([impact.com: contracts explained][impact-contracts]). That page says nothing about the terms being public before applying. So these are **unknown until the owner applies**:

- Bass Pro's own wording or placement rules for disclosure.
- Any rule on link format, deep links, or link attributes.
- Where links may appear (for example email, social media, or coupon pages).
- Rules on using Bass Pro product images, logos or prices.

### 3.3 impact.com's Master Program Agreement

Every impact.com programme sits under its Master Program Agreement, effective from 2025-04-01 ([impact.com Master Program Agreement][impact-mpa]). It sets the frame but leaves the details to each brand:

- **Programme terms live in "Partner Contracts".** These "contain terms and conditions that are supplemental to, modify or replace this Master Program Agreement and are created using the 'Insertion Order' function on the Platform" (§1.2).
- **Creatives.** The brand grants a licence "to use the ad creative solely to the extent necessary to perform the Services". "Any additional requirements regarding Partner's use of Advertiser's ad creative are to be contained in an Insertion Order as 'Special Terms'" (§4.1).
- **Forbidden methods** unless the brand agrees in writing: "use of fake redirects, automated software, or other mechanisms to generate Actions", "Iframes, hidden frames", and "the use of incentives to procure Actions from End Users" (§4.2). The last one means no "buy through my link and I'll send you a lure" offers.
- **Law.** Each side "shall comply fully with any and all applicable laws, rules and regulations" (§5.1(c)). This is how the FTC's disclosure rules reach a Bass Pro affiliate, even before reading Bass Pro's own terms.
- It says nothing about `rel` attributes or `nofollow`.

### 3.4 Bass Pro's site content

Bass Pro's Terms of Use say the site's text, images and photographs belong to Bass Pro or its suppliers, and may not be copied, reproduced or displayed for public or commercial purposes without written permission (**unverified**: read only through search-engine excerpts of [Bass Pro terms of use][bps-terms]). Under the impact.com agreement, an affiliate may use only the "ad creative" the programme supplies (§4.1 above). Copying product photos or descriptions from basspro.com onto the journal is therefore not safe. The owner's own photos avoid the question.

## 4. Link marking for search engines

- **Use `sponsored`.** Google: "Mark links that are advertisements or paid placements (commonly called *paid links*) with the `sponsored` value." `nofollow` "is still an acceptable way to flag them, though `sponsored` is preferred" ([Google: qualify outbound links][g-qualify]).
- **Affiliate links are paid links.** "We ask sites participating in affiliate programs to qualify these links with `rel="sponsored"`, regardless of whether these links were created manually or dynamically." Sites that don't "may" get manual actions, and Google's "systems might also take algorithmic actions" ([Google blog, 2021-07-26][g-2021]).
- **Not a policy violation when marked.** Buying or selling links for ranking is link spam, but "It's not a violation of our policies to have such links as long as they are qualified with a rel="nofollow" or rel="sponsored" attribute value" ([Google spam policies][g-spam]). The site reputation section lists "Using affiliate links throughout a page, with links treated appropriately" as fine (same page).
- **Combining values is allowed.** "You may specify multiple `rel` values as a space- or comma-separated list" ([Google: qualify outbound links][g-qualify]). `rel="sponsored nofollow"` and `rel="sponsored noopener"` are both valid. Existing `nofollow` links don't need changing ([Google blog, 2019-09-10][g-2019]).
- **Thin affiliate content.** Google treats as spam pages whose product descriptions are "copied directly from the original merchant without any original content or added value". "Good affiliate sites add value by offering meaningful content or features", such as original reviews and testing ([Google spam policies][g-spam]). A fishing journal with real catches and the owner's own photos is the opposite of thin, as long as product blurbs aren't pasted from the shop.
- **Programmes on attributes.** Neither Amazon's documents nor impact.com's master agreement mentions `rel`, `nofollow` or `sponsored`, so they neither require nor forbid it. Bass Pro's own contract is unread (section 3.2).
- **Unpaid shop links** need no special attribute. Google uses `nofollow` only "when other values don't apply" ([Google: qualify outbound links][g-qualify]).

## 5. Images and prices: summary

| | Amazon | Bass Pro Shops |
|---|---|---|
| Copy the shop's product image into the site | No. Images may not be stored or cached (IP License §2(h)). | No, unless supplied as programme "ad creative" (impact.com MPA §4.1). Site terms forbid reuse (**unverified**). |
| Show the shop's image | Only through Creators API or PA API, or Amazon's own served links. | Only programme creatives, as the contract allows (unread). |
| Show a price | Only if Amazon serves it or it comes from the API, with a timestamp and disclaimer (§2(b), IP License §2(i)). | Unknown (contract unread). |
| Show star ratings or reviews | Only through the API (§6(t)). | Unknown. |
| Show the owner's own photo of the gear | Not restricted; it's original content. | Not restricted by anything read. |

For creel, the simplest safe design for release 1 is: shop links carry a shop name, a URL and the affiliate flag. There is no price, no remote image and no API. Gear photos are the owner's own uploads.

## 6. What this means for creel

### 6.1 What creel should do

1. **Per-link affiliate flag.** Each shop link gets a checkbox: "This is an affiliate (paid) link". Unpaid links stay unlabelled, which the FTC allows (section 1.1).
2. **Per-link label.** Every flagged link is printed with a visible label right after it, default "(paid link)" (FTC- and Amazon-approved wording, sections 1.3 and 2.2). The label text is a setting. It must not be a tooltip, hover text or icon only, because the disclosure must be "unavoidable" (section 1.2).
3. **Disclosure sentence beside each list.** Any shop-links list with at least one flagged link (gear page, catch page, and any block or widget that shows shop links) gets a short sentence directly above it. It is a setting with a plain default, for example "I earn a commission if you buy through links marked (paid link)." If the links sit in a collapsible section, the sentence goes inside it, next to the links.
4. **Programme statements.** An optional free-text setting, empty by default, shown together with that disclosure. Its help text suggests Amazon's sentence, "As an Amazon Associate I earn from qualifying purchases.", for owners who use Amazon. creel doesn't detect programmes or add the sentence itself, so nothing programme-specific is hardcoded.
5. **HTML output.** Flagged links get `rel="sponsored"` (plus `noopener` if they open in a new tab). No `noreferrer`. The `href` is the URL exactly as the owner pasted it. Links are ordinary server-rendered `<a>` elements, not JavaScript redirects.
6. **No price or image fields** on shop links, and no fetching of shop images (section 5).
7. **No hardcoded IDs or real affiliate URLs** in code, defaults, demo content or tests. Examples use `example.com`.

### 6.2 What stays with the site owner

- Joining Amazon Associates and the Bass Pro Shops programme, accepting their terms, and reading Bass Pro's contract when it's offered.
- Generating each link with the programme's own tools and pasting it in. The affiliate IDs live only in those URLs, in the owner's database.
- Ticking the affiliate flag on every paid link.
- Final disclosure wording and the programme statements, and keeping them true.
- Adding the site to the Amazon account and meeting the three-sales-in-180-days rule.
- Programme rules outside creel's pages: no Amazon links in unsolicited email, print or PDFs; no paid ads pointing at Amazon; no incentives to buy.
- Taking their own gear photos.

## Open questions

These are for the "Affiliate disclosure" decision, or could become their own tickets.

1. **Default for the affiliate flag.** Should a new shop link start as "affiliate" (safer: an unflagged paid link is the real risk) or "not affiliate"? Should creel warn when a URL looks like an affiliate link (for example Amazon's `tag=` parameter)? Detection would be a hint only, never automatic.
2. **Disclosure wording and position.** Exact default texts for the label and the sentence. Does the sentence go above the shop-links list, or just before the first flagged link? Is it one sentence per page, or one per list when a page shows several lists?
3. **Where the Amazon sentence goes.** Only beside each list that has links, or also site-wide (a footer block or shortcode the owner can place)? Footer-only fails the FTC's guidance, but a footer copy as well as the per-list copy is harmless.
4. **Pages that aren't creel's.** Ordinary posts (reports, reviews) may show gear with shop links through a block or shortcode. Does the disclosure travel with the block automatically? What about RSS feeds and the REST API, where shop links might appear without creel's templates?
5. **Retired gear.** Retired gear still shows on old catch pages. Should its shop links (possibly dead or discontinued products) still be printed there?
6. **"Price paid" field.** If the gear catalog records what the owner paid, should it ever be public? A public price next to an Amazon link could look like an Amazon price, which Amazon forbids unless it comes from the API.
7. **Click counting.** Owners often want to know which links get clicked. A server-side `/go/` redirect conflicts with Amazon's redirect and cloaking rules (section 2.4). A privacy-friendly counter that doesn't redirect (for example a `ping` attribute or a beacon) is possible, but probably not in release 1.
8. **A "How this site makes money" page.** Should creel ship a template for a fuller disclosure page, to sit alongside the per-link labels (not replace them)?
9. **Canada and other countries.** Out of scope unless the owner targets Canadian visitors. Bass Pro's Canadian programme and Amazon.ca are separate programmes with their own rules.
10. **State law.** Only federal (FTC) rules were researched. State consumer-protection laws weren't checked.

---

## Sources

All checked 2026-12-11. Dates in brackets are the page's own date, where it shows one.

US Federal Trade Commission

- `cfr-255`: 16 CFR Part 255, official CFR text, 2024 edition (source: 88 FR 48102, July 26, 2023): <https://www.govinfo.gov/content/pkg/CFR-2024-title16-vol1/xml/CFR-2024-title16-vol1-part255.xml>
- `fr-2023`: Federal Register notice adopting the revised Guides, 88 FR 48092 (2023-07-26): <https://www.govinfo.gov/content/pkg/FR-2023-07-26/html/2023-14795.htm>
- `ftc-faq`: FTC's Endorsement Guides: What People Are Asking (June 2023): <https://www.ftc.gov/business-guidance/resources/ftcs-endorsement-guides-what-people-are-asking>
- `ftc-101`: Disclosures 101 for Social Media Influencers (November 2019): <https://www.ftc.gov/business-guidance/resources/disclosures-101-social-media-influencers>

Amazon Associates

- `amz-oa`: Associates Program Operating Agreement (updated 2025-10-15): <https://affiliate-program.amazon.com/help/operating/agreement>
- `amz-policies`: Associates Program Policies, including the Participation Requirements, IP License and Commission Income Statement (updated 2026-04-14): <https://affiliate-program.amazon.com/help/operating/policies>
- `amz-compare`: Updates to the Operating Agreement (effective 2026-04-14): <https://affiliate-program.amazon.com/help/operating/compare>
- `amz-help-disclose`: Help, "Why do I have to identify myself as an Associate? How should I do this on social media?" (no date shown): <https://affiliate-program.amazon.com/help/node/topic/GHQNZAU6669EZS98>
- `amz-help-review`: Help, "Application Review Process" (no date shown): <https://affiliate-program.amazon.com/help/node/topic/G8TW5AE9XL2VX9VM>

Bass Pro Shops and impact.com

- `bps-help`: Bass Pro help, "Does Bass Pro Shops Offer an Affiliate Program?": <https://help.basspro.com/company-information-e8cd63ea/does-bass-pro-shops-offer-an-affiliate-program-051ef70b>
- `bps-affiliate`: Bass Pro Shops affiliate page (HTTP 403 to automated reading; seen through search-engine excerpts only): <https://www.basspro.com/shop/en/affiliate-program>
- `bps-terms`: Bass Pro Shops Terms of Use & Community Guidelines (seen through search-engine excerpts only): <https://www.basspro.com/b/terms-of-use-and-community-guidelines>
- `impact-aim`: impact.com agency directory, All Inclusive Marketing: <https://impact.com/agency-partner-program/directory/partner/all-inclusive-marketing>
- `impact-mpa`: impact.com Master Program Agreement (effective 2025-04-01): <https://impact.com/legal/impact.com_Master_Program_Agreement.pdf>
- `impact-contracts`: impact.com help, "Contracts Explained for Partners": <https://help.impact.com/en/support/solutions/articles/48001234655-contracts-explained-for-partners>

Google Search Central

- `g-qualify`: Qualify your outbound links to Google: <https://developers.google.com/search/docs/crawling-indexing/qualify-outbound-links>
- `g-spam`: Spam policies for Google web search: <https://developers.google.com/search/docs/essentials/spam-policies>
- `g-2021`: "A reminder on qualifying links and our link spam update" (2021-07-26): <https://developers.google.com/search/blog/2021/07/link-tagging-and-link-spam-update>
- `g-2019`: "Evolving 'nofollow' – new ways to identify the nature of links" (2019-09-10): <https://developers.google.com/search/blog/2019/09/evolving-nofollow-new-ways-to-identify>

[cfr-255]: https://www.govinfo.gov/content/pkg/CFR-2024-title16-vol1/xml/CFR-2024-title16-vol1-part255.xml
[fr-2023]: https://www.govinfo.gov/content/pkg/FR-2023-07-26/html/2023-14795.htm
[ftc-faq]: https://www.ftc.gov/business-guidance/resources/ftcs-endorsement-guides-what-people-are-asking
[ftc-101]: https://www.ftc.gov/business-guidance/resources/disclosures-101-social-media-influencers
[amz-oa]: https://affiliate-program.amazon.com/help/operating/agreement
[amz-policies]: https://affiliate-program.amazon.com/help/operating/policies
[amz-compare]: https://affiliate-program.amazon.com/help/operating/compare
[amz-help-disclose]: https://affiliate-program.amazon.com/help/node/topic/GHQNZAU6669EZS98
[amz-help-review]: https://affiliate-program.amazon.com/help/node/topic/G8TW5AE9XL2VX9VM
[bps-help]: https://help.basspro.com/company-information-e8cd63ea/does-bass-pro-shops-offer-an-affiliate-program-051ef70b
[bps-affiliate]: https://www.basspro.com/shop/en/affiliate-program
[bps-terms]: https://www.basspro.com/b/terms-of-use-and-community-guidelines
[impact-aim]: https://impact.com/agency-partner-program/directory/partner/all-inclusive-marketing
[impact-mpa]: https://impact.com/legal/impact.com_Master_Program_Agreement.pdf
[impact-contracts]: https://help.impact.com/en/support/solutions/articles/48001234655-contracts-explained-for-partners
[g-qualify]: https://developers.google.com/search/docs/crawling-indexing/qualify-outbound-links
[g-spam]: https://developers.google.com/search/docs/essentials/spam-policies
[g-2021]: https://developers.google.com/search/blog/2021/07/link-tagging-and-link-spam-update
[g-2019]: https://developers.google.com/search/blog/2019/09/evolving-nofollow-new-ways-to-identify
