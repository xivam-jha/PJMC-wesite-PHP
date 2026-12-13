PJMC New Offer Video - Phase 2
================================

इस package में केवल Admin Panel module है।

1) database.sql
   phpMyAdmin में import/run करें।

2) /admin/video_offers/
   ये files अपने project में इसी path पर upload करें:
   - _bootstrap.php
   - index.php
   - add.php
   - insert.php
   - edit.php
   - update.php
   - delete.php
   - toggle.php

3) Sidebar
   /admin/includes/sidebar.php में MANAGEMENT section के अंदर यह link जोड़ें:

   <a href="/admin/video_offers/index.php" class="nav-link">
       <span class="nav-icon">
           <i class="fa-solid fa-video"></i>
       </span>
       <span class="nav-text">
           New Offer Video
       </span>
   </a>

   इसे Upcoming Events के आसपास रखना ठीक रहेगा।

4) Upload folders automatically create होंगे:
   /uploads/video_offers/posters/
   /uploads/video_offers/videos/
   /uploads/video_offers/voices/

5) Phase 2 में:
   - Add
   - Edit
   - Delete
   - Active/Inactive
   - Poster/Video/Voice upload
   - All/Class/Selected Student targeting
   - Dashboard delay
   - Frequency
   - Show From / Show Until
   - Display order

Phase 3 में Student Dashboard eligibility + popup + 2-second video launch आएगा।
Phase 5 में secure video delivery / stream protection आएगा।
