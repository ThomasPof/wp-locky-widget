document.addEventListener("DOMContentLoaded", () => {
	LockyWidget.init();
});

const LockyWidget = {
	// Éléments du DOM stockés pour éviter les redondances de querySelector
	elements: {},
	baseUrl: "",
	lockNames: {},
	lockColorMap: {},
	colorPalette: [
		"#ef4444",
		"#3b82f6",
		"#10b981",
		"#f59e0b",
		"#8b5cf6",
		"#ec4899",
	],

	/**
	 * Initialisation principale du widget
	 */
	init() {
		// Sécurité si les données globales injectées par WP manquent
		if (typeof lockyWidgetData === "undefined" || !lockyWidgetData.root_url)
			return;

		this.baseUrl = lockyWidgetData.root_url;
		this.cacheElements();

		if (!this.elements.lockSelect || !this.elements.lockForm) return;

		this.initEventListeners();
		this.loadWidgetData();
	},

	/**
	 * Mise en cache des références du DOM
	 */
	cacheElements() {
		this.elements = {
			lockSelect: document.getElementById("lk-lockSelect"),
			lockForm: document.getElementById("lk-lock-form"),
			initialLoading: document.getElementById("lk-initial-loading"),
			resultBox: document.getElementById("lk-resultBox"),
			submitBtn: document.getElementById("lk-submitBtn"),
			lockCalendar: document.getElementById("lk-global-calendar-wrapper"),
			calendarEl: document.getElementById("lk-calendar-component"),
			legendEl: document.getElementById("lk-calendar-legend"),
			bookingModal: document.getElementById("lk-booking-modal"),
			closeModal: document.getElementById("lk-close-modal"),
			startDateInput: document.getElementById("lk-startDate"),
			cancelModal: document.getElementById("lk-cancel-modal"),
			closeCancelModal: document.getElementById("lk-close-cancel-modal"),
			cancelForm: document.getElementById("lk-cancel-form"),
			confirmCancelBtn: document.getElementById("lk-confirmCancelBtn"),
			cancelResIdInput: document.getElementById("lk-cancel-res-id"),
			cancelCodeInput: document.getElementById("lk-cancelCode"),
			cancelResultBox: document.getElementById("lk-cancelResultBox"),
			newBookingBtn: document.getElementById("lk-new-booking-btn"),
		};
	},

	/**
	 * Groupement de tous les écouteurs d'événements
	 */
	initEventListeners() {
		// Soumission du formulaire
		this.elements.lockForm.addEventListener("submit", (e) =>
			this.handleFormSubmit(e),
		);

		// Fermeture de la modale (Clic croix)
		if (this.elements.closeModal) {
			this.elements.closeModal.addEventListener("click", () =>
				this.closeBookingModal(),
			);
		}

		// Fermeture de la modale (Clic à l'extérieur)
		window.addEventListener("click", (e) => {
			if (e.target === this.elements.bookingModal) {
				this.closeBookingModal();
			}
			if (e.target === this.elements.cancelModal) {
				this.closeCancelModal();
			}
		});

		if (this.elements.closeCancelModal) {
			this.elements.closeCancelModal.addEventListener("click", () =>
				this.closeCancelModal(),
			);
		}
		this.elements.cancelForm.addEventListener("submit", (e) =>
			this.handleCancelSubmit(e),
		);
		this.elements.newBookingBtn.addEventListener("click", () => {
			if (this.elements.bookingModal)
				this.openBookingModal();
		});
	},

	/**
	 * Chargement séquentiel des données (Cadenas puis Réservations)
	 */
	loadWidgetData() {
		fetch(`${this.baseUrl}list-locks`)
			.then((res) => res.json())
			.then((locksData) => {
				// 1. On traite d'abord la liste des cadenas pour hydrater "this.lockNames"
				this.populateLockSelect(locksData);

				// 2. On initialise le calendrier, qui récupère lui-même les réservations du mois affiché
				this.initFullCalendar();
				this.elements.initialLoading.style.display = "none";
			})
			.catch((err) => {
				console.error("Locky Error:", err);
				this.elements.initialLoading.textContent =
					"Erreur de chargement du widget.";
			});
	},

	/**
	 * Remplissage du select des cadenas
	 */
	populateLockSelect(data) {
		if (!data.success || !data.locks.length) {
			throw new Error(data.error || "Aucun cadenas disponible.");
		}

		data.locks.forEach((lock) => {
			const option = document.createElement("option");
			option.textContent = lock.lockAlias || lock.lockName || `Cadenas #${lock.lockId}`;
			option.value = lock.lockId + '|' + option.textContent;

			this.lockNames[lock.lockId] = option.textContent;
			this.elements.lockSelect.appendChild(option);
		});
	},

	/**
	 * Traitement de l'envoi du formulaire de réservation
	 */
	handleFormSubmit(e) {
		e.preventDefault();

		this.setSubmitState(true);
		this.elements.resultBox.style.display = "none";

		const formData = new FormData(this.elements.lockForm);

		fetch(`${this.baseUrl}generate-code`, {
			method: "POST",
			body: formData,
		})
			.then((res) => res.json())
			.then((data) => {
				this.elements.resultBox.style.display = "block";
				if (data.success) {
					this.elements.resultBox.innerHTML = `
                    Votre code vous a été envoyé par SMS : <strong>${data.code}</strong><br>
                    <small>Valide du ${data.startDate} au ${data.endDate}</small><br><br>
										<strong>Vérifie le matos AVANT de voler. En cas de dégradation, vous serez tenu responsable si cela est découvert par le prochain emprunteur.</strong>
                `;
					this.elements.lockForm.style.display = "none"; // Cache le formulaire après succès
					// recharge les réservations (avec la nouvelle) pour la période affichée
					if (this.calendarInstance) this.calendarInstance.refetchEvents();
				} else {
					this.elements.resultBox.textContent =
						data.error || "Erreur de génération.";
				}
			})
			.catch(() => {
				this.elements.resultBox.style.display = "block";
				this.elements.resultBox.textContent =
					"Une erreur technique est survenue.";
			})
			.finally(() => {
				this.setSubmitState(false);
			});
	},

	/**
	 * UI : Gère l'état de chargement du bouton submit
	 */
	setSubmitState(isLoading) {
		this.elements.lockForm.style.pointerEvents = isLoading ? "none" : "auto";
		this.elements.lockForm.style.opacity = isLoading ? "0.6" : "1";
		this.elements.lockForm.style.cursor = isLoading ? "not-allowed" : "default";
		this.elements.submitBtn.disabled = isLoading;
		this.elements.submitBtn.textContent = isLoading
			? "Génération..."
			: "Obtenir mon code d'accès";
	},

	setSubmitCancelState(isLoading) {
		this.elements.cancelForm.style.pointerEvents = isLoading ? "none" : "auto";
		this.elements.cancelForm.style.opacity = isLoading ? "0.6" : "1";
		this.elements.cancelForm.style.cursor = isLoading
			? "not-allowed"
			: "default";
		this.elements.confirmCancelBtn.disabled = isLoading;
		this.elements.confirmCancelBtn.textContent = isLoading
			? "Annulation..."
			: "Confirmer l'annulation";
	},

	resetCancelResultBox() {
		this.elements.cancelResultBox.style.display = "none";
		this.elements.cancelResultBox.textContent = "";
		this.elements.cancelResultBox.classList.remove(
			"is-neutral",
			"is-success",
			"is-error",
		);
	},

	setCancelResultState(status, message) {
		this.elements.cancelResultBox.classList.remove(
			"is-neutral",
			"is-success",
			"is-error",
		);
		this.elements.cancelResultBox.classList.add(`is-${status}`);
		this.elements.cancelResultBox.style.display = "block";
		this.elements.cancelResultBox.textContent = message;
	},

    openBookingModal() {
        if (this.elements.bookingModal)
            this.elements.bookingModal.style.display = "flex";
        document.body.style.overflow = "hidden"; // Empêche le scroll du body quand la modale est ouverte
    },

	/**
	 * UI : Fermeture propre de la modale de réservation
	 */
	closeBookingModal() {
		if (this.elements.bookingModal)
			this.elements.bookingModal.style.display = "none";
		if (this.elements.resultBox) this.elements.resultBox.style.display = "none";
		if (this.elements.lockForm) {
			this.elements.lockForm.reset();
			this.elements.lockForm.style.display = "block";
		}
		this.elements.lockForm.reset();
        document.body.style.overflow = ""; // Réactive le scroll du body lorsque la modale est fermée
		this.setSubmitState(false);
	},

	/**
	 * Attribution d'une couleur cohérente par ID de cadenas
	 */
	getLockColor(lockId) {
		if (!this.lockColorMap[lockId]) {
			const index = Object.keys(this.lockColorMap).length;
			this.lockColorMap[lockId] =
				this.colorPalette[index % this.colorPalette.length];
		}
		return this.lockColorMap[lockId];
	},

	/**
	 * UI : Calendrier estompé et non cliquable pendant la récupération des réservations
	 */
	setCalendarLoading(isLoading) {
		this.elements.calendarEl.classList.toggle("lk-is-loading", isLoading);
		this.elements.calendarEl.setAttribute("aria-busy", isLoading);
	},

	formatLocalDate(date) {
		const pad = (n) => String(n).padStart(2, "0");
		return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
	},

	/**
	 * Récupère les réservations du mois affiché, +/- 2 mois, et les convertit en événements FullCalendar
	 */
	fetchReservations(fetchInfo) {
		// Le milieu de la plage visible tombe toujours dans le mois affiché (grille ou liste)
		const middle = new Date((fetchInfo.start.getTime() + fetchInfo.end.getTime()) / 2);
		const rangeStart = new Date(middle.getFullYear(), middle.getMonth() - 2, 1);
		const rangeEnd = new Date(middle.getFullYear(), middle.getMonth() + 3, 1); // exclu

		const params = new URLSearchParams({
			start: this.formatLocalDate(rangeStart),
			end: this.formatLocalDate(rangeEnd),
		});

		return fetch(`${this.baseUrl}get-all-reservations?${params}`)
			.then((res) => res.json())
			.then((data) => {
				if (!data.success) throw new Error(data.error || "Erreur de chargement.");

				const events = data.reservations.map((res) => {
					const startDate = new Date(res.start_date);
					const endDate = new Date(res.start_date);
					endDate.setDate(startDate.getDate() + (parseInt(res.duration_days) || 1));

					return {
						id: res.id, // CRUCIAL : On passe l'ID SQL de la réservation
						title:
							res.client_name + (res.client_phone ? ` (${res.client_phone})` : ""),
						start: res.start_date,
						end: endDate.toISOString().split("T")[0],
						allDay: true,
						backgroundColor: this.getLockColor(res.lock_id),
						color: this.getLockColor(res.lock_id),
					};
				});

				this.renderLegend();
				return events;
			});
	},

	/**
	 * Initialisation et configuration de FullCalendar
	 */
	initFullCalendar() {
		if (!this.elements.calendarEl || typeof FullCalendar === "undefined")
			return;

		this.elements.lockCalendar.style.display = "block"; // Affiche le calendrier une fois les données prêtes

		const calendar = new FullCalendar.Calendar(this.elements.calendarEl, {
			initialView: window.innerWidth < 768 ? "listMonth" : "dayGridMonth",
			locale: "fr",
			firstDay: 1,
			headerToolbar: {
				left: "prev,next today",
				center: "",
				right: "title",
			},
			buttonText: { today: "Aujourd'hui" },
			// Appelé au premier affichage puis à chaque changement de mois
			events: (fetchInfo, successCallback, failureCallback) => {
				this.fetchReservations(fetchInfo)
					.then(successCallback)
					.catch(failureCallback);
			},
			// Appelé au début et à la fin de chaque récupération des réservations
			loading: (isLoading) => this.setCalendarLoading(isLoading),
			height: "auto",
			dateClick: (info) => {
				const dayElement = info.dayEl;
				if (dayElement.classList.contains("fc-day-past")) return; // Ignore les jours passés
				if (this.elements.startDateInput)
					this.elements.startDateInput.value = info.dateStr;
				if (this.elements.bookingModal)
					this.openBookingModal();
			},

			// AJOUT : Injection HTML personnalisée du bouton de suppression dans le badge de l'événement
			eventContent: function (arg) {
				let titleEl = document.createElement("span");
				titleEl.textContent = arg.event.title;

				let deleteBtn = document.createElement("span");
				deleteBtn.innerHTML = "×"; // Ou '×' si tu préfères une croix
				deleteBtn.className = "lk-delete-btn";
				deleteBtn.title = "Annuler cette réservation";

				// On intercepte le clic sur la poubelle pour éviter qu'il déclenche d'autres actions
				deleteBtn.addEventListener("click", (e) => {
					e.stopPropagation();
					LockyWidget.openCancelModal(arg.event.id);
				});

				let arrayOfNodes = [titleEl, deleteBtn];
				return { domNodes: arrayOfNodes };
			},
			eventClick: function (info) {
				LockyWidget.openCancelModal(info.event.id);
				// On peut éventuellement afficher une modale d'info sur la réservation ici
				// Mais on ne fait rien pour l'instant
			},
			windowResize: function (arg) {
				if (window.innerWidth < 768) {
					arg.view.calendar.changeView("listMonth"); // Bascule en liste sur mobile
				} else {
					arg.view.calendar.changeView("dayGridMonth"); // Repasse en grille sur desktop
				}
			},
		});

		this.calendarInstance = calendar; // On garde une copie de l'instance pour refresh plus tard
		calendar.render();
	},
	/**
	 * Génération de la légende des puces de couleur
	 */
	renderLegend() {
		if (!this.elements.legendEl) return;
		this.elements.legendEl.innerHTML = "";

		Object.keys(this.lockColorMap).forEach((lockId) => {
			const labelWrapper = document.createElement("div");
			labelWrapper.style.cssText =
				"display: flex; align-items: center; gap: 6px;";

			const pastille = document.createElement("span");
			pastille.style.cssText = `display: inline-block; width: 12px; height: 12px; border-radius: 3px; background-color: ${this.lockColorMap[lockId]};`;

			const label = document.createElement("span");
			label.style.cssText = "color: #475569; font-weight: 500;";
			label.textContent =
				this.lockNames[lockId] || `Cadenas #${lockId.substr(-4)}`;

			labelWrapper.appendChild(pastille);
			labelWrapper.appendChild(label);
			this.elements.legendEl.appendChild(labelWrapper);
		});
	},

	// 4. Ajoute les méthodes d'UI et de soumission Ajax d'annulation à la suite de ton objet
	openCancelModal(reservationId) {
		if (!reservationId) return;
		this.elements.cancelResIdInput.value = reservationId;
		this.elements.cancelModal.style.display = "flex";
        document.body.style.overflow = "hidden"; // Empêche le scroll du body quand la modale est ouverte
	},

	closeCancelModal() {
		this.elements.cancelModal.style.display = "none";
		this.resetCancelResultBox();
		this.elements.cancelForm.reset();
		this.setSubmitCancelState(false);
        document.body.style.overflow = ""; // Réactive le scroll du body lorsque la modale est fermée
	},

	handleCancelSubmit(e) {
		e.preventDefault();

		this.setSubmitCancelState(true);

		const resId = this.elements.cancelResIdInput.value;
		const code = this.elements.cancelCodeInput.value;

		this.setCancelResultState("neutral", "Vérification...");

		fetch(`${this.baseUrl}cancel-reservation`, {
			method: "POST",
			headers: {
				"Content-Type": "application/x-www-form-urlencoded",
			},
			body: `id=${resId}&code=${encodeURIComponent(code)}`,
		})
			.then((res) => res.json())
			.then((data) => {
				if (data.success) {
					this.setCancelResultState(
						"success",
						"Réservation annulée ! Le calendrier se met à jour...",
					);

					// Retrait dynamique de l'événement sur le calendrier sans recharger la page
					if (this.calendarInstance) {
						const eventToTarget = this.calendarInstance.getEventById(resId);
						if (eventToTarget) eventToTarget.remove();
					}

					setTimeout(() => {
						this.closeCancelModal();
					}, 2000);
				} else {
					this.setCancelResultState(
						"error",
						data.error || "Une erreur est survenue.",
					);
				}
			})
			.catch(() => {
				this.setCancelResultState(
					"error",
					"Erreur de communication avec le serveur.",
				);
			})
			.finally(() => {
				this.setSubmitCancelState(false);
			});
	},
};
