// Lightweight IndexedDB helper for Northfreak reservations
(function(window){
  const DB_NAME = 'northfreak_db';
  const STORE = 'reservations';
  const DB_VERSION = 1;

  function openDB(){
    return new Promise((resolve, reject) => {
      try {
        const req = indexedDB.open(DB_NAME, DB_VERSION);
        req.onupgradeneeded = function(e){
          const db = e.target.result;
          if (!db.objectStoreNames.contains(STORE)){
            const store = db.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });
            store.createIndex('createdAt', 'createdAt', { unique: false });
          }
        };
        req.onsuccess = function(){ resolve(req.result); };
        req.onerror = function(){ reject(req.error); };
      } catch (err) { reject(err); }
    });
  }

  async function addReservation(entry){
    const db = await openDB();
    return new Promise((resolve, reject) => {
      try {
        const tx = db.transaction(STORE, 'readwrite');
        const store = tx.objectStore(STORE);
        const req = store.add(entry);
        req.onsuccess = function(ev){
          // update localStorage snapshot for backward-compat
          getAllReservations().then(list => {
            try { localStorage.setItem('reservations', JSON.stringify(list)); } catch(e){}
            try { const bc = new BroadcastChannel('reservations_channel'); bc.postMessage('updated'); } catch(e){}
          }).catch(()=>{});
          resolve(req.result);
        };
        req.onerror = function(){ reject(req.error); };
      } catch (err) { reject(err); }
    });
  }

  async function getAllReservations(){
    const db = await openDB();
    return new Promise((resolve, reject) => {
      try {
        const tx = db.transaction(STORE, 'readonly');
        const store = tx.objectStore(STORE);
        const req = store.getAll();
        req.onsuccess = function(){
          const arr = req.result || [];
          arr.sort((a,b)=>{
            const ad = a.createdAt? Date.parse(a.createdAt):0;
            const bd = b.createdAt? Date.parse(b.createdAt):0;
            return bd - ad;
          });
          resolve(arr);
        };
        req.onerror = function(){ reject(req.error); };
      } catch (err) { reject(err); }
    });
  }

  async function deleteAllReservations(){
    const db = await openDB();
    return new Promise((resolve, reject) => {
      try {
        const tx = db.transaction(STORE, 'readwrite');
        const store = tx.objectStore(STORE);
        const req = store.clear();
        req.onsuccess = function(){
          try { localStorage.setItem('reservations', JSON.stringify([])); } catch(e){}
          try { const bc = new BroadcastChannel('reservations_channel'); bc.postMessage('updated'); } catch(e){}
          resolve(true);
        };
        req.onerror = function(){ reject(req.error); };
      } catch (err) { reject(err); }
    });
  }

  async function deleteReservation(id){
    const db = await openDB();
    return new Promise((resolve, reject) => {
      try {
        const tx = db.transaction(STORE, 'readwrite');
        const store = tx.objectStore(STORE);
        const req = store.delete(Number(id));
        req.onsuccess = function(){
          // refresh snapshot and notify
          getAllReservations().then(list => {
            try { localStorage.setItem('reservations', JSON.stringify(list)); } catch(e){}
            try { const bc = new BroadcastChannel('reservations_channel'); bc.postMessage('updated'); } catch(e){}
            resolve(true);
          }).catch(()=> resolve(true));
        };
        req.onerror = function(){ reject(req.error); };
      } catch (err) { reject(err); }
    });
  }

  function formatDateDDMMYYYY(d){
    try{
      const dt = (d instanceof Date) ? d : new Date(d);
      const dd = String(dt.getDate()).padStart(2,'0');
      const mm = String(dt.getMonth()+1).padStart(2,'0');
      const yyyy = dt.getFullYear();
      return dd + '-' + mm + '-' + yyyy;
    } catch(e) { return '' + d; }
  }

  // expose
  window.NFDB = {
    openDB, addReservation, getAllReservations, deleteReservation, deleteAllReservations, formatDateDDMMYYYY
  };

})(window);
