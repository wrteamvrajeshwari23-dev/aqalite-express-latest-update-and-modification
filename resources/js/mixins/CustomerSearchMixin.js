import axios from 'axios';

/**
 * Customer picker that does not need the whole customer list: matches come from the customers API, 20 at a time, as the user
 * types (name / mobile / email), and only once the picker is shown. Customers already chosen stay in the option list so their
 * chips keep their names (the list API sends the names of the customers its own rows use, see `seedCustomers`).
 *
 * Use: `mixins: [CustomerSearchMixin]`, `<AppSelect v-model="ids" :options="userOptions" label-key="label" multiple
 * :internal-search="false" :loading="loadingUsers" @search-change="searchUsers" />`, and call `loadCustomers()` when the
 * picker appears (`type === 'user'`).
 */
export default {
    data() {
        return { userOptions: [], loadingUsers: false, userSearchTimer: null, userSearchSeq: 0 };
    },
    beforeUnmount() { clearTimeout(this.userSearchTimer); },
    methods: {
        userOption(u) {
            const extra = [u.email, u.mobile].filter(Boolean).join(' · ');
            return { id: u.id, label: u.name ? (extra ? `${u.name} (${extra})` : u.name) : '#' + u.id };
        },
        // Names the page already has for the customers of its rows: first options, before anything is searched.
        seedCustomers(users) {
            const have = new Set(this.userOptions.map(o => String(o.id)));
            (users || []).forEach(u => { if (!have.has(String(u.id))) this.userOptions.push(this.userOption(u)); });
        },
        // First load when the picker is shown (once), and each search after that.
        loadCustomers() {
            if (!this.userOptionsLoaded) { this.userOptionsLoaded = true; this.fetchCustomers(''); }
        },
        searchUsers(query) {
            clearTimeout(this.userSearchTimer);
            this.userSearchTimer = setTimeout(() => this.fetchCustomers(query), 300);
        },
        fetchCustomers(query) {
            const seq = ++this.userSearchSeq;
            this.loadingUsers = true;
            const search = (query || '').trim();
            axios.get(this.$apiUrl + '/customers', { params: { limit: 20, offset: 0, sort_by: 'id', sort_dir: 'desc', ...(search ? { search } : {}) } })
                .then(res => {
                    if (seq !== this.userSearchSeq) return;
                    const found = ((res.data && res.data.data) || []).map(u => this.userOption(u));
                    const ids = new Set(found.map(o => String(o.id)));
                    const chosen = (Array.isArray(this.typeIdsList) ? this.typeIdsList : []).map(String);
                    // keep the chosen customers in the list so their chips keep their names
                    const keep = this.userOptions.filter(o => chosen.includes(String(o.id)) && !ids.has(String(o.id)));
                    this.userOptions = [...found, ...keep];
                })
                .catch(() => { /* the picker keeps its current options; typing again retries */ })
                .finally(() => { if (seq === this.userSearchSeq) this.loadingUsers = false; });
        },
    },
};
