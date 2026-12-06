# Care Hospital website — business report

Date: 2026-12-06 · For the owner's web business · Not part of the website · Not financial, tax or legal advice: an accountant should check tax and the structure before money moves.

## සිංහල සාරාංශය

- **Care Hospital ව්‍යාපෘතිය:** ඉන්වොයිසිය LKR 72,000. යාළුවාගේ කොටස 5,000 යි, hosting සහ domain 7,750 යි, ඔබේ කොටස 20,000 යි. ඒ ටික අඩු කළාම 39,250 ඉතුරු වෙනවා. Claude Max එක මාසයකට 37,968 යි. ඒක ගෙව්වාම ඉතුරු වෙන්නේ **1,282** යි.
- **Claude Max මාසිකව තියාගන්න නම්:** මාසෙකට සයිට් **0.64ක්** (ඒ කියන්නේ ආසන්න වශයෙන් මාස 3කට සයිට් 2ක්) LKR 72,000 ට විකුණන්න ඕනේ. එතකොට පාඩු නෑ.
- **මාසෙකට සයිට් 2ක් විකුණුවොත්:** ලාභ ආන්තිකය 56% යි. පළමු අවුරුද්දේ ලාභය දළ වශයෙන් LKR 729,000 යි. ඔබේ කාලය (පැය) මේ ගණනට ඇතුළත් නැහැ.
- **වෙළඳපොළ:** සාමාන්‍ය business සයිට් එකක් LKR 45,000–150,000 අතර. clinic සයිට් LKR 75,000 සිට, booking අමතරව. ඔබේ සයිට් එකේ booking, doctor portal, admin සහ සිංහල/ඉංග්‍රීසි දෙකම තියෙනවා. ඒ නිසා **LKR 72,000 අඩු මිලක්**.
- **නිර්දේශිත මිල:** Clinic Basic 75,000 · Hospital Standard 150,000 · Hospital Plus 225,000. ඒවට අමතරව අවුරුදු care plan එකක් 30,000 ක්. hosting, domain සහ updates ඒකට ඇතුළත්. ඔබට ඒකට යන වියදම 7,750 යි.

## 1. This project (Care Hospital, Kelaniya)

Inputs: the invoice and the owner's own budget, from the 2026-12-06 conversation.

| line | LKR |
| --- | ---: |
| Invoice (advance 36,000 + final 36,000) | 72,000 |
| Friend's share | −5,000 |
| Hosting 2GB, 1 year | −2,750 |
| .lk domain, 1 year | −5,000 |
| Owner's share (pay) | −20,000 |
| Left before tools | 39,250 |
| Claude Max, 1 month | −37,968 |
| **Left over** | **1,282** |

SMS is off, so it costs nothing. If the hospital later turns SMS on, that cost should be billed to the hospital, not taken from this budget.

**Takeaway:** at LKR 72,000, this job pays for the owner's share and exactly one month of Claude Max. Owner time is not costed anywhere.

## 2. The repeatable offer: "hospital/clinic website"

Model: one unit is one website project at LKR 72,000. Each project's own costs are first-year hosting, the domain and a referral share: 12,750 in total, counted in full for every project. The only fixed monthly cost is Claude Max at 37,968. Startup cost is zero (existing laptop, code base reused). Ramp: 1 site a month for months 1–4, then 2 a month. Capacity: 3 a month. Tool: founder-cfo `unit_economics.py` (run with days_per_month = 1, so its "per day" reads as "per month").

| result | value |
| --- | ---: |
| Contribution per site | LKR 59,250 (82%) |
| Break-even | 0.64 sites a month (37,968 ÷ 59,250) |
| Profit margin at 2 sites a month | 56% |
| Year 1 revenue / operating profit | LKR 1,440,000 / 729,384 |
| Cash needed before it pays back | 0 |

What-ifs (same tool):

| scenario | margin at plan | year 1 profit (LKR) |
| --- | ---: | ---: |
| Base | 56% | 729,384 |
| Price −10% | 51% | 585,384 |
| Volume −20% | 49% | 492,384 |
| Unit costs +15% | 53% | 691,134 |
| Volume −50% (half the ramp, 10 sites) | 30% | 136,884 |
| Price 60,000 | 47% | 489,384 |
| Price 90,000 | 65% | 1,089,384 |

**The line to watch is volume.** With half the sales, year-1 profit falls by 81% (from 729,384 to 136,884). Claude Max is a fixed cost, so every month without a sale loses 37,968.

**Three ways to improve the margin:**
1. **Raise the price to the market rate** (see the ladder in §4). Going to 90,000 alone adds LKR 360,000 to year 1.
2. **Bill hosting and domain separately as a yearly care plan** instead of absorbing them. That lifts the contribution from 59,250 to 67,000 per site, and renewals keep paying after year 1.
3. **Pay the referral share only on referred jobs.** It is counted on every site here, so this model is the worst case.

**Not costed:** the owner's hours. The Care Hospital build was a large custom system, with booking, an admin panel, a doctor portal, two languages and tests. Reusing this code base is what makes 2 sites a month realistic. A from-scratch build would not be.

## 3. Competitors (public prices, Sri Lanka, checked 2026-12-06)

| who | what they sell | price (LKR) | source |
| --- | --- | --- | --- |
| Mobiz | Starter (up to 5 pages) / Growth; first-year hosting, domain and maintenance included (2026 promotion); separate medical/healthcare offer with booking and SMS reminders | 95,000 / 145,000 | [mobiz.lk packages](https://mobiz.lk/web-design-packages-in-sri-lanka), [mobiz.lk medical](https://mobiz.lk/medical-healthcare-website-design) |
| Wowzoo | Clinic website; live booking calendar quoted separately | from 75,000 | [web.wowzoo.lk](https://web.wowzoo.lk/clinic-website-design/) |
| Hiiiive | Static / dynamic / e-commerce | 23,700 / 55,300 / 84,000 | [hiiiive.lk](https://hiiiive.lk/pricing-web-development.html) |
| E Lanka Solution | Starter / business / e-commerce | 45,000 / 95,000 / 180,000+ | [elankasolution.com](https://elankasolution.com/website-design-packages-sri-lanka) |
| Web Factory | Guide: mid-range / premium custom; domain and hosting 5,000–15,000 a year | 50,000–150,000 / 120,000–199,900 | [webfactory.lk](https://webfactory.lk/how-much-does-website-design-cost-in-sri-lanka-in-2026/) |
| Tectera | Guide: 5–10 page CMS site | 85,000–180,000 | [tectera.com](https://tectera.com/web-design-packages-sri-lanka/) |
| CodeMyPage | Small business site | from 10,000 | [codemypage.com](https://codemypage.com/pricing) |
| eChannelling / Doc990 | Substitute: shared channelling platforms that hospitals join instead of building their own (eChannelling says 260+ hospitals) | per booking, not a site price | [echannelling.com](https://www.echannelling.com/company), [dialog.lk Doc990](https://www.dialog.lk/value-added-services/doc990) |

**The gap:** none of these vendors publishes a price for a hospital site with its own channelling. Booking is either an extra quoted case by case (Wowzoo) or listed without a price (Mobiz). The shared platforms send patients to their own brand. That leaves an opening for a fixed-price package that is:

- the hospital's own bilingual site;
- with its own booking and doctor portal;
- with no per-booking fee.

## 4. Pricing (recommendation)

No buyer panel was run, so there is no Van Westendorp range. This ladder is set from the competitor prices above and the CFO margin. Test it on the next 2–3 quotes before treating it as final.

| tier | what's in it | price (LKR) | margin note |
| --- | --- | ---: | --- |
| Clinic Basic | bilingual site, doctors, timetable, contact form | 75,000 | in line with Wowzoo's starting price |
| **Hospital Standard** (lead offer) | + online booking with queue numbers, admin panel, staff roles | **150,000** | the middle of the market's custom-site range |
| Hospital Plus | + doctor portal, SMS-ready, careers/academy pages, translations admin | 225,000 | above the premium custom range, justified by booking and portal |
| Care plan (yearly) | hosting, domain, updates, backups | 30,000 a year | costs about 7,750, so about 22,000 a year per client |

**Opening offer to test:** Hospital Standard at 150,000, with the first year's care plan included. Show Care Hospital as the live example (with the hospital's permission).

Care Hospital paid 72,000 for what is closer to the Plus tier. That was a launch or friend price; it is not the rate to repeat.

## Sources

- Owner's invoice and budget (conversation, 2026-12-06).
- founder-cfo `unit_economics.py` output (inputs listed in §2).
- Competitor links are in the §3 table.
