(function(){
    
document.addEventListener('DOMContentLoaded', function(){
    var wrapper = document.getElementById('wca-wrapper');
    if(!wrapper) return;

    var form = document.getElementById('wca-form');
    var input = document.getElementById('wca-code');
    var result = document.getElementById('wca-result');

    function toast(text, t){
        t = t || 2000;
        var el = document.createElement('div');
        el.className = 'wca-toast';
        el.textContent = text;
        document.body.appendChild(el);
        setTimeout(function(){ el.classList.add('show'); }, 10);
        setTimeout(function(){ el.classList.remove('show'); setTimeout(function(){ el.remove(); },300); }, t);
    }

    function esc(s){ return String(s||''); }

    function shake(el){
        el.classList.remove('wca-shake');
        void el.offsetWidth;
        el.classList.add('wca-shake');
        setTimeout(function(){ el.classList.remove('wca-shake'); },600);
    }

    function ensureModal(){
        if(document.getElementById('wca-qr-modal')) return;
        var modal = document.createElement('div');
        modal.id = 'wca-qr-modal';
        modal.className = 'wca-qr-modal';
        modal.setAttribute('role','dialog');
        modal.setAttribute('aria-modal','true');
        modal.innerHTML = '<div class="wca-qr-inner" role="document"><button class="wca-close-qr" aria-label="Kapat">×</button><div id="wca-qr"></div></div>';
        document.body.appendChild(modal);

        modal.querySelector('.wca-close-qr').addEventListener('click', function(){ modal.style.display='none'; });

        modal.addEventListener('click', function(e){
            if(e.target === modal) modal.style.display='none';
        });

        document.addEventListener('keydown', function(e){
            if(e.key === 'Escape'){
                var m = document.getElementById('wca-qr-modal');
                if(m) m.style.display='none';
            }
        });
    }

    function displaySuccess(ssid, wifi){
        result.innerHTML = '';
        var card = document.createElement('div'); card.className = 'wca-success';
        var p = document.createElement('p'); p.className='wca-ok'; p.textContent = '✅ Doğru Kod!'; card.appendChild(p);
        var s = document.createElement('p'); s.innerHTML = 'SSID: <strong>' + ssid + '</strong>'; card.appendChild(s);

        var wrap = document.createElement('div'); wrap.className = 'wca-pass-wrap';
        var pw = document.createElement('input'); pw.type='password'; pw.readOnly=true; pw.value=wifi; pw.className='wca-pass';
        wrap.appendChild(pw);

        var toggle = document.createElement('button'); toggle.type='button'; toggle.className='wca-toggle'; toggle.textContent='Göster';
        toggle.addEventListener('click', function(){ if(pw.type==='password'){ pw.type='text'; toggle.textContent='Gizle'; } else { pw.type='password'; toggle.textContent='Göster'; } });
        wrap.appendChild(toggle);

        var copy = document.createElement('button'); copy.type='button'; copy.className='wca-copy'; copy.textContent='Kopyala';
        copy.addEventListener('click', function(){ navigator.clipboard.writeText(wifi).then(function(){ toast(WCA.strings.copied); }); });
        wrap.appendChild(copy);

        card.appendChild(wrap);

        var qrbtn = document.createElement('button'); qrbtn.type='button'; qrbtn.className='wca-qrbtn'; qrbtn.textContent='QR Göster';
        qrbtn.style.marginTop = '5px';
        qrbtn.addEventListener('click', function(){
            ensureModal();
            var modal = document.getElementById('wca-qr-modal');
            var qrDiv = modal.querySelector('#wca-qr');
            qrDiv.innerHTML = '';
            var qrText = 'WIFI:T:WPA;S:' + ssid + ';P:' + wifi + ';;';
            new QRCode(qrDiv, { text: qrText, width:220, height:220 });
            modal.style.display = 'flex';
        });
        card.appendChild(qrbtn);

        result.appendChild(card);

        // localStorage kaydet
        try {
            var key = 'wca_success';
            localStorage.setItem(key, JSON.stringify({ssid:ssid,wifi:wifi}));
        } catch(e){}
    }

    function removeStoredCode(){
        try { localStorage.removeItem('wca_success'); } catch(e){}
    }

    form.addEventListener('submit', function(e){
        e.preventDefault();
        var code = input.value.trim();
        if(!code) return;
        result.textContent = WCA.strings.checking;

        var fd = new FormData();
        fd.append('action','wca_check_code');
        fd.append('code',code);
        fd.append('wca_nonce',WCA.nonce);

        fetch(WCA.ajax_url, { method:'POST', credentials:'same-origin', body: fd })
        .then(function(r){ return r.json(); })
        .then(function(json){
            if(json && json.success){
                var wifi = esc(json.data.wifi);
                var ssid = esc(json.data.ssid);
                displaySuccess(ssid,wifi);
            } else {
                var msg = (json && json.data && json.data.message) ? json.data.message : 'Geçersiz kod.';
                result.innerHTML = '<p class="wca-error">❌ ' + esc(msg) + '</p>';
                shake(input);
                removeStoredCode();
            }
        }).catch(function(err){
            console.error(err);
            result.textContent = WCA.strings.server_error;
        });
    });

    // Yüklenince: Eğer localStorage var ve sunucudan güncel kod doğrulanırsa göster, yoksa kaldır
    try {
        var stored = localStorage.getItem('wca_success');
        if(stored){
            var obj = JSON.parse(stored);

            // Sunucudan güncel kodu kontrol et (admin tarafından oluşturulan günlük kod)
            var fd = new FormData();
            fd.append('action','wca_refresh_code');
            fd.append('wca_nonce', WCA.nonce);

            fetch(WCA.ajax_url, { method:'POST', credentials:'same-origin', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(json){
                if(json && json.success && json.data && json.data.code){
                    // Eğer localStorage kod sunucudan farklı ise kaldır
                    displaySuccess(obj.ssid,obj.wifi); // geçici olarak göster
                    // Kod kontrolü server-side yapılır; bu şekilde eski kayıt kalkar
                    removeStoredCode();
                }
            }).catch(function(){});
        }
    } catch(e){}
});
})();
