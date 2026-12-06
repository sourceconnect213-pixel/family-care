# Media made with ElevenLabs (2026-12-06)

All of these were generated with AI. They show a typical Sri Lankan hospital, **not** F Care Hospital's real building, staff or patients. They are sample content that the hospital can replace at any time.

| file | what it is | made with |
| --- | --- | --- |
| `reception-loop.mp4` | 5-second muted clip: slow push-in through a waiting area (1280×720, 511 KB) | Kling 2.5 Turbo, started from the reception photo |
| `reception-poster.jpg` | first frame of the clip | |
| `../../assets/sample/*.jpg` | the 9 photos used as sample content in the preview: home, about, 4 departments, academy, 2 articles | GPT Image 2.5, generated once each |

## Where they are used

- **Photos:** only in the sample data (`tools/lib/sample_data.php`), which fills the preview and the test databases. The live website shows only photos the hospital uploads in the admin panel (Website content, Departments, Courses, News & tips). The sample photos are never written into the live database.
- **Video:** not on the website. Patients use the site on phones and slow connections, so pages carry no video. It's for social media or a waiting-room screen. If you want it on the home page later, show it on large screens only (1024 px and wider), load the poster first, and skip it when the visitor has asked for reduced motion or reduced data use.

Credits used: 9 photos × about 190 plus the video at about 2,120, roughly 3,830 of the account's monthly credits.
