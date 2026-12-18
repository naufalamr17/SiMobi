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
        errors: {}, review: null, conflict: false, signedOut: false, collapsed: {}, failedUploads: {},
        summary(person, index) {
            const fields = Object.keys(this.errors).filter(key => key.startsWith('people.'+index+'.')).length;
            const quote = person.legs.reduce((total, leg) => total + Number(leg.quote||0), 0);
            const proofs = person.legs.filter(leg => leg.proof || (this.payload.reason==='Cuti Roster' && person.proof && leg.reuse_leave)).length;
            return [person.type==='Employee' ? (person.nik || 'Select employee') : (person.name || person.type),
                proofs+'/'+person.legs.length+' leg proofs', 'Quotes IDR '+quote.toLocaleString('en-US'),
                fields ? fields+' fields to check' : ''].filter(Boolean).join(' · ');
        },
        async toggle(person) {
            const closing = !this.collapsed[person.id];
            if (closing) {
                await this.save();
                if (this.dirty) return;
            }
            this.collapsed[person.id] = closing;
        },
        async reconnect() {
            this.busy = true;
            try {
                const response = await fetch(url+'/session', {headers:{Accept:'application/json'},cache:'no-store'});
                if (!response.ok) throw new Error('Sign in with the original account and retry.');
                const session = await response.json();
                document.querySelector('meta[name="csrf-token"]').content = session.csrf;
                this.signedOut = false;
                if (session.status !== 'draft' || session.revision !== this.revision) {
                    this.conflict = true;
                    this.status = 'This draft has changed. Review the saved copy.';
                } else {
                    this.status = 'Signed in. Retry any failed uploads.';
                    await this.save();
                }
            } catch(error) {
                this.status=error.message;
            } finally {
                this.busy=false;
            }
        },
        async copyDraft() {
            this.busy=true;
            try {
                const result = await this.send('/copy',{payload:this.payload,revision:this.revision});
                this.dirty=false;
                window.location.assign(result.url);
            } catch(error) {
                this.status=error.message;
            } finally {
                this.busy=false;
            }
        },
        init() {
            if (!this.payload.people.length) this.addPerson();
            this.$watch('payload', () => {
                this.dirty = true;
                this.review = null;
                sequence++;
                if (!this.conflict && !this.signedOut) this.status = 'Unsaved';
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
            if (!['PerDin','Cuti Roster'].includes(this.payload.reason)) {
                this.addLeg(this.payload.people.at(-1),'Flight');
            }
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
            if ([401,419].includes(response.status)) {
                this.signedOut=true;
                throw new Error('Sign in again in another tab, then reconnect here.');
            }
            if (!response.ok) {
                const result = await response.json().catch(() => ({}));
                if (!file) {
                    this.errors = result.errors || {};
                    this.$nextTick(() => this.focusField(Object.keys(this.errors)[0] || ''));
                } else if (result.errors?.file) {
                    throw new Error(result.errors.file[0]);
                }
                throw new Error(response.status === 422 ? 'Check highlighted entries.' : 'Request failed. Retry.');
            }
            return response.json();
        },
        async save() {
            clearTimeout(timer);
            if (saving) await saving;
            if (this.conflict || this.signedOut || !this.dirty) return;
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
            if (!input.files.length || this.conflict || this.signedOut) return;
            const data = new FormData();
            data.append('leg',item.id);
            data.append('file',input.files[0]);
            this.uploading++;
            input.disabled = true;
            try {
                const result = await this.send('/proof',data);
                item.proof = result.proof;
                item.filename = input.files[0].name;
                delete this.failedUploads[item.id];
                if (input.id) delete this.errors[input.id];
                input.value='';
            } catch (error) {
                this.failedUploads[item.id]=error.message;
                this.status = error.message;
            } finally {
                this.uploading--;
                input.disabled = false;
            }
        },
        async submit() {
            if (this.busy || this.uploading || this.signedOut || this.conflict) return;
            const failed = this.payload.people.some(person=>[person,...person.legs].some(item=>this.failedUploads[item.id]));
            if (failed) {
                this.status='Retry or dismiss failed uploads before submitting.';
                return;
            }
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
            const person = this.payload.people[key.split('.')[1]];
            if (person) this.collapsed[person.id]=false;
            this.$nextTick(() => {
                const field=document.getElementById(key) || document.getElementById(key.split('.').slice(0,2).join('.')) || this.$refs.errors;
                field?.scrollIntoView({block:'center'});
                field?.focus();
            });
        },
    };
}
