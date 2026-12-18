package app.espai.views.events;

import app.espai.dao.EventSerials;
import app.espai.dao.Events;
import app.espai.dao.Halls;
import app.espai.dao.ProductionVersions;
import app.espai.dao.Productions;
import app.espai.dao.ReservationSummaries;
import app.espai.dao.Venues;
import app.espai.filter.EventFilter;
import app.espai.filter.EventSerialFilter;
import app.espai.filter.HallFilter;
import app.espai.filter.ProductionVersionFilter;
import app.espai.model.Event;
import app.espai.model.EventSerial;
import app.espai.model.EventStatus;
import app.espai.model.Hall;
import app.espai.model.Production;
import app.espai.model.Season;
import app.espai.model.Venue;
import app.espai.views.SeasonContext;
import app.espai.views.UserContext;
import jakarta.annotation.PostConstruct;
import jakarta.enterprise.context.RequestScoped;
import jakarta.faces.context.ExternalContext;
import jakarta.faces.context.FacesContext;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import jakarta.transaction.Transactional;
import java.time.LocalDate;
import java.time.temporal.ChronoUnit;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.LinkedList;
import java.util.List;
import java.util.Map;
import java.util.stream.Collectors;
import rocks.xprs.runtime.db.Range;

/**
 *
 * @author rborowski
 */
@Named
@RequestScoped
public class EventIndexView {

  public enum VisibilityFilter {ALL, ONLY_VISIBLE, ONLY_HIDDEN}

  @Inject
  private SeasonContext seasonContext;

  @Inject
  private UserContext userContext;

  @Inject
  private Events events;

  @Inject
  private Venues venues;

  @Inject
  private Halls halls;

  @Inject
  private Productions productions;

  @Inject
  private ProductionVersions productionVersions;
  
  @Inject
  private EventSerials eventSerials;

  @Inject
  private ReservationSummaries reservationSummaries;

  private Season currentSeason;

  private LocalDate startDate;
  private LocalDate endDate;
  private List<Production> selectedProductions;
  private List<Long> selectedProductionIds;
  private List<Venue> selectedVenues;
  private List<Long> selectedVenueIds;
  private VisibilityFilter visibility;
  private boolean filtered = false;

  private LocalDate prevWeek;
  private LocalDate nextWeek;

  private List<Event> eventList;
  private List<Event> selectedEventList;
  private List<Production> productionList;
  private List<Venue> venueList;
  private Map<Long, Long> ticketsSold = new HashMap<>();
  
  // bulk edit
  private List<EventSerial> eventSerialList;
  
  private EventSerial updateEventSerial;
  private boolean removeEventSerial;
  private EventStatus updateEventStatus;
  private Boolean updateEventHidden;
  private Boolean updateEventReservable;

  @PostConstruct
  public void init() {

    currentSeason = seasonContext.getCurrentSeason();

    initFilterLists();
    EventFilter eventFilter = getFilter();

    // filter by halls
    eventList = new LinkedList<>(events.list(eventFilter).getItems());

    eventFilter.setParentEventIsNull(false);
    List<Event> childResult = events.list(eventFilter).getItems();
    childResult.forEach(r -> {
      if (!eventList.contains(r.getParentEvent())) {
        eventList.add(r.getParentEvent());
      }
    });
    eventList.sort(Event.DEFAULT_ORDER);

    reservationSummaries.getTicketSales(eventList).forEach(
            t -> ticketsSold.put(t.getEvent().getId(), t.getTicketsSold()));
  }

  private void initFilterLists() {

    EventFilter allEventsFilter;

    if (userContext.isRestricted()) {
      allEventsFilter = userContext.getEventFilter();
    } else {
      allEventsFilter = new EventFilter();
    }
    allEventsFilter.setSeason(currentSeason);

    List<Event> allEvents = events.list(allEventsFilter).getItems();

    productionList = allEvents
            .stream()
            .map(e -> e.getProduction() != null ? e.getProduction().getProduction() : null)
            .distinct()
            .sorted(Production.DEFAULT_ORDER)
            .collect(Collectors.toList());

    venueList = allEvents
            .stream()
            .map(e -> e.getHall().getVenue())
            .distinct()
            .sorted(Venue.DEFAULT_ORDER)
            .collect(Collectors.toList());
    
    EventSerialFilter serialFilter = new EventSerialFilter();
    serialFilter.setSeason(currentSeason);
    eventSerialList = new ArrayList<>(eventSerials.list(serialFilter).getItems());
  }

  private EventFilter getFilter() {

    ExternalContext econtext = FacesContext.getCurrentInstance().getExternalContext();

    EventFilter eventFilter;
    if (userContext.isRestricted()) {
      eventFilter = userContext.getEventFilter();
    } else {
      eventFilter = new EventFilter();
    }
    eventFilter.setSeason(currentSeason);

    // filter by selected venues
    if (!userContext.isRestricted()) {
      selectedVenues = new LinkedList<>();
      String[] venueParams = econtext.getRequestParameterValuesMap().get("venue");
      if (venueParams != null) {
        for (String id : venueParams) {
          try {
            Venue v = venues.get(Long.parseLong(id));
            if (v != null) {
              selectedVenues.add(v);
            }
          } catch (NumberFormatException ex) {
            // ignore
          }
        }

        HallFilter hallFilter = new HallFilter();
        hallFilter.setVenues(selectedVenues);
        List<Hall> hallList = halls.list(hallFilter).getItems();
        eventFilter.setHalls(hallList);
        
        if (!selectedVenues.isEmpty()) {
          selectedVenueIds = selectedVenues.stream().map(Venue::getId).toList();
        }

        filtered |= !selectedVenues.isEmpty();
      }

      // filter by production
      String[] productionParams = econtext.getRequestParameterValuesMap().get("production");
      if (productionParams != null) {
        selectedProductions = new LinkedList<>();
        for (String id : productionParams) {
          try {
            Production p = productions.get(Long.parseLong(id));
            if (p != null) {
              selectedProductions.add(p);
            }

            ProductionVersionFilter versionFilter = new ProductionVersionFilter();
            versionFilter.setProductions(selectedProductions);

            eventFilter.setProductions(productionVersions.list(versionFilter).getItems());
          } catch (NumberFormatException ex) {
            // ignore
          }
        }
        
        if (!selectedProductions.isEmpty()) {
          selectedProductionIds = selectedProductions.stream().map(Production::getId).toList();
        }

        filtered |= !selectedProductions.isEmpty();
      }

      String hiddenParameter = econtext.getRequestParameterMap().get("hidden");
      if (hiddenParameter != null) {
        switch (hiddenParameter) {
          case "true": 
            eventFilter.setHidden(true);
            filtered = true;
            break;
          case "false":
            eventFilter.setHidden(false);
            filtered = true;
            break;
          default: break;
        }
      }
      
      String reservableParameter = econtext.getRequestParameterMap().get("reservable");
      if (reservableParameter != null) {
        switch (reservableParameter) {
          case "true": 
            eventFilter.setReservable(true);
            filtered = true;
            break;
          case "false":
            eventFilter.setReservable(false);
            filtered = true;
            break;
          default: break;
        }
      }
      
      String[] statusParameters = econtext.getRequestParameterValuesMap().get("status");
      if (statusParameters != null) {
        List<EventStatus> statusList = new ArrayList<>();
        for (String s : statusParameters) {
          try {
            statusList.add(EventStatus.valueOf(s));
          } catch (IllegalArgumentException | NullPointerException ex) {
            // ignore
          }
        }
        
        eventFilter.setStatuses(statusList);
        filtered |= !statusList.isEmpty();
      }
    }

    return eventFilter;
  }
  
  @Transactional
  public void applyBulkUpdate() {
    for (Event e : selectedEventList) {
      
      if (removeEventSerial) {
        e.setEventSerial(null);
      } else if (updateEventSerial != null) {
        e.setEventSerial(updateEventSerial);
      }
      
      if (updateEventHidden != null) {
        e.setHidden(true);
      }
      
      if (updateEventReservable != null) {
        e.setReservable(true);
      }
      
      if (updateEventStatus != null) {
        e.setStatus(updateEventStatus);
      }
      
      events.save(e);
    }
    
    init();
  }

  private Range<LocalDate> calculateWeekForDate(LocalDate currentDate) {
    LocalDate startRange = currentDate;

    int dayOfWeek = currentDate.getDayOfWeek().getValue();
    if (dayOfWeek != 1) {
      startRange = currentDate.minus(dayOfWeek - 1, ChronoUnit.DAYS);
    }

    LocalDate endRange = startRange.plus(6, ChronoUnit.DAYS);

    return new Range<>(startRange, endRange);
  }

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the currentSeason
   */
  public Season getCurrentSeason() {
    return currentSeason;
  }

  /**
   * @param currentSeason the currentSeason to set
   */
  public void setCurrentSeason(Season currentSeason) {
    this.currentSeason = currentSeason;
  }

  /**
   * @return the startDate
   */
  public LocalDate getStartDate() {
    return startDate;
  }

  /**
   * @param startDate the startDate to set
   */
  public void setStartDate(LocalDate startDate) {
    this.startDate = startDate;
  }

  /**
   * @return the endDate
   */
  public LocalDate getEndDate() {
    return endDate;
  }

  /**
   * @param endDate the endDate to set
   */
  public void setEndDate(LocalDate endDate) {
    this.endDate = endDate;
  }

  /**
   * @return the selectedProductions
   */
  public List<Production> getSelectedProductions() {
    return selectedProductions;
  }

  /**
   * @param selectedProductions the selectedProductions to set
   */
  public void setSelectedProductions(List<Production> selectedProductions) {
    this.selectedProductions = selectedProductions;
  }

  /**
   * @return the selectedVenues
   */
  public List<Venue> getSelectedVenues() {
    return selectedVenues;
  }

  /**
   * @param selectedVenues the selectedVenues to set
   */
  public void setSelectedVenues(List<Venue> selectedVenues) {
    this.selectedVenues = selectedVenues;
  }

  /**
   * @return the selectedProductionIds
   */
  public List<Long> getSelectedProductionIds() {
    return selectedProductionIds;
  }

  /**
   * @param selectedProductionIds the selectedProductionIds to set
   */
  public void setSelectedProductionIds(List<Long> selectedProductionIds) {
    this.selectedProductionIds = selectedProductionIds;
  }

  /**
   * @return the selectedVenueIds
   */
  public List<Long> getSelectedVenueIds() {
    return selectedVenueIds;
  }

  /**
   * @param selectedVenueIds the selectedVenueIds to set
   */
  public void setSelectedVenueIds(List<Long> selectedVenueIds) {
    this.selectedVenueIds = selectedVenueIds;
  }

  /**
   * @return the visibility
   */
  public VisibilityFilter getVisibility() {
    return visibility;
  }

  /**
   * @param visibility the visibility to set
   */
  public void setVisibility(VisibilityFilter visibility) {
    this.visibility = visibility;
  }

  /**
   * @return the filtered
   */
  public boolean isFiltered() {
    return filtered;
  }

  /**
   * @param filtered the filtered to set
   */
  public void setFiltered(boolean filtered) {
    this.filtered = filtered;
  }

  /**
   * @return the prevWeek
   */
  public LocalDate getPrevWeek() {
    return prevWeek;
  }

  /**
   * @param prevWeek the prevWeek to set
   */
  public void setPrevWeek(LocalDate prevWeek) {
    this.prevWeek = prevWeek;
  }

  /**
   * @return the nextWeek
   */
  public LocalDate getNextWeek() {
    return nextWeek;
  }

  /**
   * @param nextWeek the nextWeek to set
   */
  public void setNextWeek(LocalDate nextWeek) {
    this.nextWeek = nextWeek;
  }

  /**
   * @return the eventList
   */
  public List<Event> getEventList() {
    return eventList;
  }

  /**
   * @param eventList the eventList to set
   */
  public void setEventList(List<Event> eventList) {
    this.eventList = eventList;
  }

  /**
   * @return the selectedEventList
   */
  public List<Event> getSelectedEventList() {
    return selectedEventList;
  }

  /**
   * @param selectedEventList the selectedEventList to set
   */
  public void setSelectedEventList(List<Event> selectedEventList) {
    this.selectedEventList = selectedEventList;
  }

  /**
   * @return the productionList
   */
  public List<Production> getProductionList() {
    return productionList;
  }

  /**
   * @param productionList the productionList to set
   */
  public void setProductionList(List<Production> productionList) {
    this.productionList = productionList;
  }

  /**
   * @return the venueList
   */
  public List<Venue> getVenueList() {
    return venueList;
  }

  /**
   * @param venueList the venueList to set
   */
  public void setVenueList(List<Venue> venueList) {
    this.venueList = venueList;
  }

  /**
   * @return the ticketsSold
   */
  public Map<Long, Long> getTicketsSold() {
    return ticketsSold;
  }

  /**
   * @param ticketsSold the ticketsSold to set
   */
  public void setTicketsSold(Map<Long, Long> ticketsSold) {
    this.ticketsSold = ticketsSold;
  }

  /**
   * @return the eventSerialList
   */
  public List<EventSerial> getEventSerialList() {
    return eventSerialList;
  }

  /**
   * @param eventSerialList the eventSerialList to set
   */
  public void setEventSerialList(List<EventSerial> eventSerialList) {
    this.eventSerialList = eventSerialList;
  }

  /**
   * @return the updateEventSerial
   */
  public EventSerial getUpdateEventSerial() {
    return updateEventSerial;
  }

  /**
   * @param updateEventSerial the updateEventSerial to set
   */
  public void setUpdateEventSerial(EventSerial updateEventSerial) {
    this.updateEventSerial = updateEventSerial;
  }

  /**
   * @return the removeEventSerial
   */
  public boolean isRemoveEventSerial() {
    return removeEventSerial;
  }

  /**
   * @param removeEventSerial the removeEventSerial to set
   */
  public void setRemoveEventSerial(boolean removeEventSerial) {
    this.removeEventSerial = removeEventSerial;
  }

  /**
   * @return the updateEventStatus
   */
  public EventStatus getUpdateEventStatus() {
    return updateEventStatus;
  }

  /**
   * @param updateEventStatus the updateEventStatus to set
   */
  public void setUpdateEventStatus(EventStatus updateEventStatus) {
    this.updateEventStatus = updateEventStatus;
  }

  /**
   * @return the updateEventHidden
   */
  public Boolean getUpdateEventHidden() {
    return updateEventHidden;
  }

  /**
   * @param updateEventHidden the updateEventHidden to set
   */
  public void setUpdateEventHidden(Boolean updateEventHidden) {
    this.updateEventHidden = updateEventHidden;
  }

  /**
   * @return the updateEventReservable
   */
  public Boolean getUpdateEventReservable() {
    return updateEventReservable;
  }

  /**
   * @param updateEventReservable the updateEventReservable to set
   */
  public void setUpdateEventReservable(Boolean updateEventReservable) {
    this.updateEventReservable = updateEventReservable;
  }
  //</editor-fold>

}
