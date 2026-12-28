import Alpine from 'alpinejs';
import './flight-map';

import trip from './trip';
Alpine.data('trip', trip);
Alpine.data('dashboardLayout', user => ({
    workFirst: false,
    init() {
        const key = `simobi.workFirst.${user}`;
        try {
            this.workFirst = localStorage.getItem(key) === 'true';
        } catch {
            return;
        }
        this.$watch('workFirst', value => {
            try {
                localStorage.setItem(key, String(value));
            } catch {
                // Keep the layout usable when browser storage is disabled.
            }
        });
    },
}));

Alpine.data('reportTable', () => ({
    page: 1, size: 12, count: 0, query: '',
    init() {
        this.$watch('tab', () => {
            this.query = '';
            this.refresh(1);
        });
        this.$watch('query', () => this.refresh(1));
        this.$watch('size', () => this.refresh(1));
        this.refresh(1);
    },
    refresh(page) {
        const table = this.$root.querySelector(`[data-tab="${this.tab}"]`);
        const term = this.query.trim().toLowerCase();
        let count = 0;
        this.page = page;
        for (const row of table.tBodies[0].rows) {
            const text = (row.dataset.search || '') + ' ' + row.textContent;
            const matches = text.toLowerCase().includes(term);
            row.hidden = !matches || Math.floor(count / this.size) !== page - 1;
            if (matches) count++;
        }
        this.count = count;
    },
}));
Alpine.data('changeDraft', (url, hasErrors) => {
    let timer;
    let currentSave = Promise.resolve();
    return {
        version:null, opened:false, loading:false, uploads:0, status:'', conflict:false,
        async request(endpoint, body) {
            const response=await fetch(endpoint,{method:'POST',body,headers:{Accept:'application/json',...(typeof body==='string'?{'Content-Type':'application/json'}:{})}});
            if(response.status===409){
                this.conflict=true;
                throw new Error('A newer version exists. Open a fresh tab to compare before submitting.');
            }
            if(!response.ok) {
                const result=await response.json().catch(()=>({}));
                throw new Error(result.errors?.file?.[0] || 'Could not save. Check your sign-in and retry.');
            }
            return response.json();
        },
        async openDraft(){
            if(this.opened || this.loading || !this.$refs.dialog.open) return;
            this.loading=true;
            try{
                const data = new FormData(this.$refs.edit);
                const result=await this.request(url,data);
                this.version=result.version;
                if(!hasErrors && result.version){
                    for(const [name,value] of Object.entries(result.fields)){
                        const input=this.$refs.edit.elements.namedItem(name);
                        if(input && input.type!=='file') input.value=value??'';
                    }
                    this.status='Saved edits restored';
                }
                this.opened=true;
            }catch(error){this.status=error.message;}
            finally{this.loading=false;}
        },
        changed(){
            clearTimeout(timer);
            timer=setTimeout(()=>this.saveDraft(),650);
        },
        saveDraft(){
            clearTimeout(timer);
            if(!this.opened || this.conflict) return;
            currentSave=currentSave.then(async()=>{
                if(this.conflict) return;
                const values=new FormData(this.$refs.edit);
                const fields={};
                for(const [name,value] of values){
                    if(name==='reason'||name.startsWith('proposed[')) fields[name]=value;
                }
                const data=Object.fromEntries([...values].filter(([key])=>key!=='reason'&&!key.startsWith('proposed[')));
                data.fields=fields;
                data.version=this.version;
                this.status='Saving…';
                const result=await this.request(url,JSON.stringify(data));
                this.version=result.version;
                this.status='Saved for 24 hours';
            }).catch(error=>{this.status=error.message;});
        },
        async attach(endpoint,id,input,target){
            if(!input.files.length) return;
            this.uploads++;
            const data=new FormData();
            data.append('_token',this.$refs.edit.elements._token.value);
            data.append('leg',id);
            data.append('file',input.files[0]);
            try{
                const result=await this.request(endpoint,data);
                target.value=result.proof;
                this.status='Evidence attached';
                this.saveDraft();
            }catch(error){input.value='';this.status=error.message;}
            finally{this.uploads--;}
        },
        submitted(){
            clearTimeout(timer);
            this.opened=false;
        }
    };
});
window.Alpine = Alpine;

Alpine.start();
