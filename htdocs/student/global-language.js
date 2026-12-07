/* PJMC GLOBAL STUDENT LANGUAGE SYSTEM
   Hindi = normal
   Maithili = natural + हल्का मजेदार
   Dashboard stores selection in localStorage: pjmc_language
*/
(function(){
  const DICT = {
    'Study Materials': ['पढ़ाई की सामग्री','पढ़ाइक पिटारा 📚'],
    'Study Material': ['स्टडी मटेरियल','पढ़ाइक खजाना 📚'],
    'Materials': ['सामग्री','पढ़ाइक सामान'],
    'Available': ['उपलब्ध','मिलि रहल छै 😄'],
    'Not Available': ['उपलब्ध नहीं','एखन नै छै 😄'],
    'Home': ['होम','घर-आँगन 🏠'],
    'Study': ['स्टडी','पढ़ाइ करू 📚'],
    'Memory': ['मेमोरी','यादक पिटारा 📸'],
    'Profile': ['प्रोफाइल','हमर हाल-चाल 👤'],
    'My Profile': ['मेरी प्रोफाइल','हमर प्रोफाइल 😎'],
    'View Profile': ['प्रोफाइल देखें','प्रोफाइल देखू'],
    'Notifications': ['सूचनाएँ','की नवका खबर छै? 👀'],
    'Fees': ['फीस','फीसक हिसाब-किताब 💰'],
    'Paid': ['जमा','जमा भऽ गेल'],
    'Pending': ['बाकी','एखन बाकी छै 😄'],
    'Results': ['परिणाम','नंबरक हाल देखू 📊'],
    'Academic': ['शैक्षणिक','पढ़ाइक हाल'],
    'Documents': ['दस्तावेज़','कागज-पत्तर सभ 📂'],
    'Certificates': ['प्रमाण-पत्र','प्रमाण-पत्तर'],
    'Gallery': ['गैलरी','यादक पिटारा 📸'],
    'Photos & Videos': ['फोटो और वीडियो','फोटो आ वीडियो'],
    'Notes & PDF': ['नोट्स और PDF','नोट्स आ PDF'],
    'Homework': ['गृहकार्य','गृहकार्य कऽ लेलहुँ कि एखनहुँ बाकी छै? 😂'],
    'Daily Assignment': ['दैनिक कार्य','आजुक काज'],
    'AI Teacher': ['AI शिक्षक','हमर AI गुरुजी 🤖'],
    '24×7 Help': ['24×7 सहायता','24×7 मदद, गुरुजी हाजिर 😄'],
    'Notice': ['सूचना','सुनू-सुनू! 📢'],
    'Latest': ['नवीनतम','नवका खबर'],
    'Quick Status': ['त्वरित स्थिति','झटपट हालचाल 😄'],
    'Student Status': ['छात्र स्थिति','विद्यार्थीक हाल'],
    'Fee Status': ['फीस स्थिति','फीसक हाल'],
    'Current Class': ['वर्तमान कक्षा','अहाँक कक्षा'],
    'Roll Number': ['रोल नंबर','रोल नंबर'],
    'Student Information': ['छात्र जानकारी','अहाँक पूरा परिचय'],
    'Admission No.': ['नामांकन संख्या','नामांकन नंबर'],
    'Father Name': ['पिता का नाम','पिताक नाम'],
    'Mobile': ['मोबाइल','मोबाइल नंबर'],
    'Status': ['स्थिति','स्थिति'],
    'Latest Notice': ['नवीनतम सूचना','नवका खबर 📢'],
    'Upcoming Events': ['आगामी कार्यक्रम','आगाँ की होमय वाला छै 📅'],
    'Half Yearly Examination': ['अर्धवार्षिक परीक्षा','अर्धवार्षिक परीक्षा'],
    'Upcoming': ['आगामी','आगाँ अछि'],
    'Achievements': ['उपलब्धियाँ','अहाँक कमाल 😄'],
    'Chat': ['चैट','बात करू 💬'],
    'Quote of the Day': ['आज का विचार','आइक विचार 🌟'],
    'Birthday Corner': ['जन्मदिन कॉर्नर','जन्मदिनक कोना 🎂'],
    'Open': ['खोलें','खोलू तऽ देखी 👀'],
    'Open Gallery': ['गैलरी खोलें','गैलरी खोलू 📸'],
    'Download': ['डाउनलोड','डाउनलोड करू'],
    'Save': ['सेव करें','बचा के रखू 💾'],
    'Edit': ['संपादित करें','थोड़ा सुधार करू 😄'],
    'Delete': ['हटाएँ','हटा दीअ'],
    'Cancel': ['रद्द करें','रहऽ दे'],
    'Back': ['वापस','पाछू चलू'],
    'Search': ['खोजें','खोजू तऽ भेटत'],
    'Submit': ['जमा करें','जमा करू'],
    'Upload': ['अपलोड करें','ऊपर चढ़ा दीअ 😄'],
    'Login': ['लॉगिन','अंदर चलू'],
    'Logout': ['लॉगआउट','चलू आब, फेर भेटब! 🚪'],
    'No data available': ['कोई डेटा उपलब्ध नहीं है','एखन एतय किछु नै छै 😄'],
    'No material available': ['कोई सामग्री उपलब्ध नहीं है','एखन पढ़ाइक सामान नै छै 😄'],
    'No notifications': ['कोई सूचना नहीं है','एखन कोनो खबर नै छै 😄'],
    'No results found': ['कोई परिणाम नहीं मिला','किछु नै भेटल 😅'],
    'Loading...': ['लोड हो रहा है...','रुकू बाबा, आबि रहल छै... 😄'],
    'Success': ['सफल','वाह! काम तऽ बढ़िया भऽ गेल! 🎉'],
    'Error': ['त्रुटि','अरे बाप रे! किछु गड़बड़ भऽ गेल! 😵'],
    'Welcome Back,': ['वापसी पर स्वागत है,','फेर सँ स्वागत अछि, 😄'],
    'My Gallery': ['मेरी गैलरी','हमर यादक पिटारा 📸'],
    'Your memorable photos and videos': ['आपकी यादगार तस्वीरें और वीडियो','हमर पुरान-सुंदर याद सभ एतय देखू 😄'],
    'No Gallery Available': ['अभी कोई गैलरी उपलब्ध नहीं है','एखन गैलरी खाली छै 😄'],
    'New photos and videos will appear here soon': ['नई तस्वीरें और वीडियो जल्द यहाँ दिखाई देंगे।','नवका फोटो आ वीडियो जल्दिए एतय देखाएत।'],
    'Gallery खोलें': ['गैलरी खोलें','गैलरी खोलू'],
    'Welcome,': ['स्वागत है,','प्रणाम,'],
    'Class': ['कक्षा','कक्षा'],
    'English': ['अंग्रेज़ी','अंग्रेजीक झमेला 😄'],
    'Hindi': ['हिंदी','हिंदी'],
    'Mathematics': ['गणित','गणितक गप-सप 🧮'],
    'Science': ['विज्ञान','विज्ञानक जादू 🔬'],
    'Social Science': ['सामाजिक विज्ञान','समाज-विज्ञानक गप'],
    'Computer': ['कंप्यूटर','कंप्यूटरक करामात 💻'],
    'Physics': ['भौतिकी','भौतिकीक खेल ⚡'],
    'Chemistry': ['रसायन विज्ञान','रसायनक जादू 🧪'],
    'Biology': ['जीव विज्ञान','जीव-जंतु सभक कहानी 🧬'],
    'History': ['इतिहास','पुरान कथा 📜'],
    'Geography': ['भूगोल','धरतीक चक्कर 🌍'],
    'Political Science': ['राजनीति विज्ञान','राजनीतिक गप-सप 😄'],
    'Economics': ['अर्थशास्त्र','पैसाक हिसाब-किताब 💰'],
    'Business Studies': ['व्यवसाय अध्ययन','व्यापारक खेल'],
    'Accountancy': ['लेखांकन','हिसाबक किताब 📒'],
    'Folders': ['फोल्डर','पढ़ाइक पेटी 📁'],
    'Files': ['फाइलें','कागज-पत्तर'],
    'No files found': ['कोई फाइल नहीं मिली','एखन कोनो फाइल नै भेटल 😄'],
    'No folders found': ['कोई फोल्डर नहीं मिला','एखन कोनो फोल्डर नै भेटल 😄'],
    'View': ['देखें','देखू'],
    'Notice Board': ['सूचना पट्ट','खबरक पट्टी 📢'],
    'Messages': ['संदेश','गप-सप 💬'],
    'Documents & Certificates': ['दस्तावेज़ और प्रमाण-पत्र','कागज-पत्तर आ प्रमाण-पत्तर 📂'],
    'Result': ['परिणाम','नंबरक हाल 📊'],
    'Payment': ['भुगतान','पैसाक हिसाब 💰'],
    'Payment History': ['भुगतान इतिहास','पैसा कहिया जमा भेल, देखू 😄'],
    'Statement': ['स्टेटमेंट','हिसाबक पन्ना'],
    'Change Photo': ['फोटो बदलें','फोटो बदलू 📸'],
    'Delete Photo': ['फोटो हटाएँ','फोटो हटा दीअ 🗑️'],
    'Close': ['बंद करें','बन्द करू'],
    'Choose File': ['फाइल चुनें','फाइल चुनू'],
    'No Photo': ['कोई फोटो नहीं','फोटो तऽ गायब छै 😄']
  };

  const lang = localStorage.getItem('pjmc_language') || 'hi';
  if(lang === 'hi' || lang === 'en') return;

  const replacement = {};
  Object.keys(DICT).forEach(function(k){
    replacement[k] = DICT[k][1];
  });

  function clean(s){ return s.replace(/\s+/g,' ').trim(); }

  function translateNode(node){
    if(node.nodeType !== 3) return;
    const original = clean(node.nodeValue || '');
    if(!original || original.length > 120) return;
    if(replacement[original]){
      const lead = (node.nodeValue || '').match(/^\s*/)?.[0] || '';
      const tail = (node.nodeValue || '').match(/\s*$/)?.[0] || '';
      node.nodeValue = lead + replacement[original] + tail;
    }
  }

  function translate(root){
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const nodes=[];
    let n;
    while(n=walker.nextNode()){
      const p=n.parentElement;
      if(p && !['SCRIPT','STYLE','NOSCRIPT','TEXTAREA','INPUT'].includes(p.tagName)) nodes.push(n);
    }
    nodes.forEach(translateNode);
  }

  function translateSpecial(){
    document.querySelectorAll('[placeholder]').forEach(function(el){
      const v=clean(el.getAttribute('placeholder')||'');
      if(v==='Search') el.setAttribute('placeholder','खोजू तऽ भेटत');
      if(v==='Search...') el.setAttribute('placeholder','खोजू तऽ भेटत');
    });
    document.querySelectorAll('[title]').forEach(function(el){
      const v=clean(el.getAttribute('title')||'');
      if(replacement[v]) el.setAttribute('title',replacement[v]);
    });
  }

  function run(){
    translate(document.body);
    translateSpecial();
  }

  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', run);
  }else{
    run();
  }

  const observer = new MutationObserver(function(mutations){
    let should=false;
    mutations.forEach(function(m){ if(m.addedNodes && m.addedNodes.length) should=true; });
    if(should) setTimeout(run,20);
  });

  if(document.body){
    observer.observe(document.body,{childList:true,subtree:true});
  }
})();
