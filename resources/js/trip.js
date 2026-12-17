function uuid() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return hex.replace(/(.{8})(.{4})(.{4})(.{4})(.{12})/, '$1-$2-$3-$4-$5');
}

export default function trip(payload, revision, url, staff) {
    let timer;
    let saving;
    let sequence = 0;
    return {
        payload, revision, staff, status: 'Draft', dirty: false, busy: false, uploading: 0,
        errors: {}, review: null, conflict: false,
        init() {
            this.$watch('payload', () => {
                this.dirty = true;
                this.review = null;
                sequence++;
                this.status = 'Unsaved';
                clearTimeout(timer);
                timer = setTimeout(() => this.save(), 850);
            });
            window.addEventListener('beforeunload', event => {
                if (this.dirty || this.uploading) {
                    event.preventDefault();
                    event.returnValue = true;
                }
            });
        },
        addPerson() {
            this.payload.people.push({id: uuid(), none: false, pocket: false, type: this.payload.reason === 'Onboarding' ? 'Onboarding' : 'Employee', legs: []});
        },
        addLeg(person,type) {
            person.legs.push({id:uuid(), type, service:'Direct', zone:'Asia/Jakarta', arrival_zone:'Asia/Jakarta',
                destination:this.payload.destination, depart:this.payload.start ? this.payload.start+'T08:00' : ''});
        },
        async send(path, body, method='POST') {
            const file = body instanceof FormData;
            const headers = {'Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content};
            if (!file) headers['Content-Type'] = 'application/json';
            const response = await fetch(url+path,{method,headers,body:file ? body : JSON.stringify(body)});
            if (response.status === 409) {
                this.conflict = true;
                throw new Error('Newer revision saved. Open saved copy in another tab to compare.');
            }
            if ([401,419].includes(response.status)) throw new Error('Sign in again in another tab, then retry.');
            if (!response.ok) {
                const result = await response.json().catch(() => ({}));
                this.errors = result.errors || {};
                this.$nextTick(() => this.$refs.errors?.focus());
                throw new Error(response.status === 422 ? 'Check highlighted entries.' : 'Request failed. Retry.');
            }
            return response.json();
        },
        async save() {
            clearTimeout(timer);
            if (saving) await saving;
            if (this.conflict || !this.dirty) return;
            const sent = sequence;
            this.status = 'Saving…';
            saving = this.send('', {payload:this.payload,revision:this.revision},'PUT')
                .then(result => {
                    this.revision = result.revision;
                    this.dirty = sent !== sequence;
                    this.status = this.dirty ? 'Unsaved' : 'Saved '+new Date().toLocaleTimeString();
                })
                .catch(error => { this.status = error.message; })
                .finally(() => { saving = null; });
            await saving;
        },
        async upload(item, input) {
            if (!input.files.length) return;
            const data = new FormData();
            data.append('leg',item.id);
            data.append('file',input.files[0]);
            this.uploading++;
            input.disabled = true;
            try {
                const result = await this.send('/proof',data);
                item.proof = result.proof;
                item.filename = input.files[0].name;
                this.errors = {};
            } catch (error) {
                input.value = '';
                this.status = error.message;
            } finally {
                this.uploading--;
                input.disabled = false;
            }
        },
        async submit() {
            this.busy = true;
            this.errors = {};
            try {
                await this.save();
                if (this.dirty || this.conflict) return;
                const result = await this.send('/submit',{revision:this.revision,confirmation:this.review?.confirmation});
                if (result.receipt) {
                    window.location.reload();
                    return;
                }
                this.status = this.review ? 'Prices or rules changed. Review again.' : 'Ready for review';
                this.review = result;
            } catch (error) {
                this.status = error.message;
            } finally {
                this.busy = false;
            }
        },
        focusField(key) {
            const field = document.getElementById(key) || document.getElementById(key.split('.').slice(0,2).join('.')) || this.$refs.form;
            field.scrollIntoView({block:'center'});
            field.focus();
        },
    };
}
