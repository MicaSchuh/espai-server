package app.espai.search;

import app.espai.businesslogic.CapacityCalculator;
import app.espai.dao.Events;
import app.espai.dao.ProductionMetaFields;
import app.espai.dao.ProductionMetaValues;
import app.espai.dao.Productions;
import app.espai.dao.ReservationTickets;
import app.espai.dao.SeatCategories;
import app.espai.dao.Venues;
import app.espai.events.ItemChangedEvent;
import app.espai.filter.EventFilter;
import app.espai.filter.ProductionMetaFieldFilter;
import app.espai.filter.SeatCategoryFilter;
import app.espai.model.Event;
import app.espai.model.FieldType;
import app.espai.model.Production;
import app.espai.model.ProductionMetaField;
import app.espai.model.ProductionMetaValue;
import app.espai.model.ReservationTicket;
import app.espai.model.SeatCategory;
import jakarta.enterprise.context.RequestScoped;
import jakarta.enterprise.event.ObservesAsync;
import jakarta.inject.Inject;
import jakarta.transaction.Transactional;
import java.io.IOException;
import java.time.LocalDateTime;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.LinkedHashMap;
import java.util.LinkedList;
import java.util.List;
import java.util.Map;
import java.util.Objects;
import java.util.logging.Level;
import java.util.logging.Logger;
import org.apache.solr.client.solrj.SolrClient;
import org.apache.solr.client.solrj.SolrServerException;
import org.apache.solr.client.solrj.request.SolrQuery;
import org.apache.solr.client.solrj.response.Group;
import org.apache.solr.client.solrj.response.GroupResponse;
import org.apache.solr.client.solrj.response.QueryResponse;
import org.apache.solr.client.solrj.util.ClientUtils;
import org.apache.solr.common.SolrDocument;
import org.apache.solr.common.SolrInputDocument;
import org.apache.solr.common.params.CommonParams;
import rocks.xprs.runtime.db.PageableFilter;
import rocks.xprs.runtime.exceptions.ResourceNotFoundException;

/**
 *
 * @author rborowski
 */
// contains a cache for already converted productions, therefore needs to be stateful
@RequestScoped
public class EventIndexManager extends AbstractIndexManager<Event> {

  @Inject
  private Events events;

  @Inject
  private Productions productions;

  @Inject
  private Venues venues;

  @Inject
  private SeatCategories seatCategories;

  @Inject
  private ProductionMetaFields metaFields;

  @Inject
  private ProductionMetaValues metaValues;

  @Inject
  private ReservationTickets reservationTickets;

  @Inject
  private ProductionIndexManager productionIndexManager;

  @Inject
  private CapacityCalculator capacityCalculator;

  private final String collectionName = "events";

  private final Map<Long, SolrInputDocument> productionCache = new HashMap<>();
  private final DateTimeFormatter dateFormatter = DateTimeFormatter.ISO_LOCAL_DATE;
  private final DateTimeFormatter timeFormatter = DateTimeFormatter.ISO_LOCAL_DATE_TIME;

  private final List<FieldType> textFacetTypes = List.of(FieldType.BOOLEAN, FieldType.TAG, FieldType.TEXT);
  private final List<FieldType> rangeFacetType = List.of(FieldType.DECIMAL, FieldType.INTEGER);

  public SearchResult<GroupedProductionResult> searchGroupedByProduction(
          EventSearchQuery searchQuery) throws IOException {

    try (SolrClient client = connect()) {

      SeatCategoryFilter seatCategoryFilter = new SeatCategoryFilter();
      List<SeatCategory> seatCategoryList = seatCategories.list(seatCategoryFilter).getItems();

      SolrQuery solrQuery = new SolrQuery();

      // return only ids, events will be read directly from database
      solrQuery.addField("id");
      solrQuery.addField("city_s");
      solrQuery.addField("venue_i");
      solrQuery.addField("production_i");

      // facets
      solrQuery.setFacet(true);
      solrQuery.setFacetMinCount(1);

      List<SearchFacet> searchFacets = getFacets(searchQuery);

      List<SearchFacet> textFacets = searchFacets.stream()
              .filter(f -> textFacetTypes.contains(f.getFieldType()))
              .toList();
      searchQuery.setFacets(textFacets);

      searchFacets.forEach(f -> solrQuery.addFacetField(f.getName()));

      // stats fields
      List<SearchStat> statList = new LinkedList<>();

      SearchStat recommendedPreset = new SearchStat("recommendedAge_i", "Altersempfehlung");
      searchQuery.getStats().stream()
              .filter(i -> Objects.equals(i.getName(), recommendedPreset.getName()))
              .findFirst()
              .ifPresent(i -> {
                recommendedPreset.setSelectedMin(i.getSelectedMin());
                recommendedPreset.setSelectedMax(i.getSelectedMax());
              });
      statList.add(recommendedPreset);

      for (SeatCategory s : seatCategoryList) {
        String categoryName = s.getName().replace(" ", "_");

        SearchStat statAvailablePreset = new SearchStat(
                "seats_available_" + categoryName + "_i",
                s.getName() + " (frei)");

        searchQuery.getStats().stream()
                .filter(i -> Objects.equals(i.getName(), statAvailablePreset.getName()))
                .findFirst()
                .ifPresent(i -> {
                  statAvailablePreset.setSelectedMin(i.getSelectedMin());
                  statAvailablePreset.setSelectedMax(i.getSelectedMax());
                });
        statList.add(statAvailablePreset);

        SearchStat statReservedSeats = new SearchStat(
                "seats_taken_" + categoryName + "_i",
                s.getName() + " (belegt)");

        searchQuery.getStats().stream()
                .filter(i -> Objects.equals(i.getName(), statReservedSeats.getName()))
                .findFirst()
                .ifPresent(i -> {
                  statReservedSeats.setSelectedMin(i.getSelectedMin());
                  statReservedSeats.setSelectedMax(i.getSelectedMax());
                });
        statList.add(statReservedSeats);
      }

      List<SearchFacet> rangeFacets = searchFacets.stream()
              .filter(f -> rangeFacetType.contains(f.getFieldType()))
              .toList();
      for (SearchFacet f : rangeFacets) {
        SearchStat rangeFacet = new SearchStat(
                f.getName(),
                f.getLabel());

        searchQuery.getStats().stream()
                .filter(i -> Objects.equals(i.getName(), rangeFacet.getName()))
                .findFirst()
                .ifPresent(i -> {
                  rangeFacet.setSelectedMin(i.getSelectedMin());
                  rangeFacet.setSelectedMax(i.getSelectedMax());
                });
        statList.add(rangeFacet);
      }

      searchQuery.setStats(statList);

      solrQuery.set("stats", true);
      solrQuery.addGetFieldStatistics(searchQuery.getStats()
              .stream()
              .map(SearchStat::getName)
              .toArray(String[]::new));

      // build query
      List<String> qBuilder = new LinkedList<>();
      if (searchQuery.getQuery() != null) {
        qBuilder.add(searchQuery.getQuery());
      }

      if (searchQuery.getSeason() != null) {
        qBuilder.add(String.format("season_i:%d", searchQuery.getSeason()));
      }

      if (searchQuery.getStatus() != null) {
        qBuilder.add(String.format("status_s:%s", searchQuery.getStatus()));
      }

      if (searchQuery.getHidden() != null) {
        qBuilder.add(String.format("hidden_b:%s", String.valueOf(searchQuery.getHidden())));
      }

      if (searchQuery.getReservable() != null) {
        qBuilder.add(String.format("reservable_b:%s", String.valueOf(searchQuery.getReservable())));
      }

      if (searchQuery.getMinDateTime() != null || searchQuery.getMaxDateTime() != null) {
        String min = searchQuery.getMinDateTime() == null
                ? "*"
                : searchQuery.getMinDateTime().format(timeFormatter);
        String max = searchQuery.getMaxDateTime() == null
                ? "*"
                : searchQuery.getMaxDateTime().format(timeFormatter);

        qBuilder.add(String.format("date_dt:[%s TO %s]", min, max));
      }

      if (searchQuery.getSerial() != null) {
        qBuilder.add(String.format("serial_i:%d", searchQuery.getSerial()));
      }

      if (searchQuery.getProductionType() != null) {
        qBuilder.add(String.format("productionType_i:%d", searchQuery.getProductionType()));
      }

      // query parameters
      if (searchQuery.getKeyword() != null && !searchQuery.getKeyword().isBlank()) {
        qBuilder.add("allFields_txt:" + ClientUtils.escapeQueryChars(searchQuery.getKeyword()));
      }

      for (SearchFacet f : textFacets) {
        for (String v : f.getSelected()) {
          qBuilder.add(f.getName() + ":\"" + ClientUtils.escapeQueryChars(v) + "\"");
        }
      }

      for (SearchStat s : searchQuery.getStats()) {
        if (s.getSelectedMin() != null || s.getSelectedMax() != null) {
          String min = s.getSelectedMin() == null ? "*" : String.valueOf(s.getSelectedMin());
          String max = s.getSelectedMax() == null ? "*" : String.valueOf(s.getSelectedMax());

          qBuilder.add(String.format("%s:[%s TO %s]", s.getName(), min, max));
        }
      }

      if (searchQuery.hasChildEvents() != null) {
        qBuilder.add(String.format("hasChildEvents_b:%s", searchQuery.hasChildEvents().toString()));
      }

      String q = String.join(" AND ", qBuilder.toArray(String[]::new));
      if (q.isBlank()) {
        q = "*:*";
      }
      solrQuery.set(CommonParams.Q, q);

      // grouping
      solrQuery.setParam("group", true);
      solrQuery.setParam("group.ngroups", true);
      solrQuery.setParam("group.limit", "300");
      solrQuery.setParam("group.field", "production_i");

      // pagination
      solrQuery.setStart(searchQuery.getOffset());
      solrQuery.setRows(searchQuery.getLimit());
      solrQuery.setSort("title_s", SolrQuery.ORDER.asc);

      QueryResponse response = client.query(collectionName, solrQuery);
      return convertProductionGroup(response, searchQuery);

    } catch (SolrServerException ex) {
      throw new IOException(ex);
    }
  }

  public List<SearchFacet> getFacetsOnly(EventSearchQuery searchQuery) throws IOException {

    try (SolrClient client = connect()) {
      SolrQuery solrQuery = new SolrQuery();

      solrQuery.setFacet(true);
      solrQuery.setFacetMinCount(1);

      List<SearchFacet> searchFacets = getFacets(searchQuery);
      searchQuery.setFacets(searchFacets);

      searchFacets.forEach(f -> solrQuery.addFacetField(f.getName()));

      List<String> qBuilder = new LinkedList<>();
      if (searchQuery.getSeason() != null) {
        qBuilder.add(String.format("season_i:%d", searchQuery.getSeason()));
      }

      if (searchQuery.getStatus() != null) {
        qBuilder.add(String.format("status_s:%s", searchQuery.getStatus()));
      }

      String q = String.join(" AND ", qBuilder.toArray(String[]::new));
      if (q.isBlank()) {
        q = "*:*";
      }
      solrQuery.set(CommonParams.Q, q);

      QueryResponse response = client.query(collectionName, solrQuery);

      EventSearchQuery updatedEventSearchQuery = new EventSearchQuery();
      updateSearchQuery(response, searchQuery, updatedEventSearchQuery);

      return updatedEventSearchQuery.getFacets();

    } catch (SolrServerException ex) {
      throw new IOException(ex);
    }
  }

  public void reindex() throws IOException {
    try (SolrClient client = connect()) {

      client.deleteByQuery(collectionName, "*:*");
      client.commit(collectionName);

      EventFilter eventFilter = new EventFilter();
      eventFilter.setParentEventIsNull(Boolean.TRUE);
      eventFilter.setOrderBy("id");
      eventFilter.setOrder(PageableFilter.Order.DESC);
      List<Event> eventList = events.list(eventFilter).getItems();

      List<SolrInputDocument> request = new ArrayList<>();
      int batchCounter = 0;
      for (Event e : eventList) {
        try {
          request.add(convert(e));
        } catch (Exception ex) {
          Logger.getLogger(EventIndexManager.class.getName()).log(
                  Level.SEVERE,
                  String.format("Error converting event %d", e.getId()),
                  ex);
        }

        if (request.size() == 1000) {
          try {
            client.add(collectionName, request);

            batchCounter++;

            if (batchCounter % 10 == 0) {
              client.commit(collectionName);
            }
          } catch (Exception ex) {
            Logger.getLogger(EventIndexManager.class.getName()).log(
                    Level.SEVERE,
                    String.format("Error adding batch ending with event %d", e.getId()),
                    ex);
          } finally {
            request = new ArrayList<>();
          }
        }
      }

      if (!request.isEmpty()) {
        try {
          client.add(collectionName, request);
        } catch (Exception ex) {
          Logger.getLogger(app.espai.search.EventIndexManager.class.getName()).log(
                  Level.SEVERE,
                  "Error last batch to Solr.",
                  ex);
        }
      }

      client.commit(collectionName);

    } catch (SolrServerException ex) {
      throw new IOException(ex);
    }
  }

  @Transactional
  public void onProductionUpdated(@ObservesAsync ItemChangedEvent event) {

    try {
      if (event.getType() == ItemChangedEvent.Type.DELETED) {
        if (event.isInstanceOf(Event.class)) {
          Event deleted = (Event) event.getItem();
          delete(deleted.getId());

          if (deleted.getParentEvent() != null) {
            try {
              upsert(List.of(events.get(deleted.getParentEvent().getId())));
            } catch (ResourceNotFoundException ex) {
              // parent already deleted
            }
          }
          return;
        }

        if (event.isInstanceOf(Production.class)) {
          return; // event is already gone, when production can be deleted
        }
      }

      // ignore non event related events
      List<Event> eventList = null;
      if (event.isInstanceOf(ProductionMetaValue.class)) {
        Production p = productions.get(((ProductionMetaValue) event.getItem())
                .getProduction().getId());

        eventList = events.listByProduction(p)
                .stream()
                .filter(e -> e.getParentEvent() == null)
                .toList();
      } else if (event.isInstanceOf(Production.class)) {
        Production v = productions.get(event.getItem().getId());
        eventList = events.listByProduction(v)
                .stream()
                .filter(e -> e.getParentEvent() == null)
                .toList();
      } else if (event.isInstanceOf(Event.class)) {
        eventList = new LinkedList<>();
        Event data = events.get(event.getItem().getId());
        if (data.getParentEvent() != null) {
          eventList.add(data.getParentEvent());
        } else {
          eventList.add(data);
        }
      } else if (event.isInstanceOf(ReservationTicket.class)) {
        eventList = new LinkedList<>();
        Event data = events.get(((ReservationTicket) event.getItem()).getReservation().getEvent().getId());

        if (data.getParentEvent() == null) {
          eventList.add(data);
        }
      }

      // TODO: seatCategories, venues, productionVersion
      if (eventList == null || eventList.isEmpty()) {
        return;
      }

      upsert(eventList);

    } catch (ResourceNotFoundException ex) {
      // parent item was already deleted
    } catch (IOException ex) {
      Logger.getLogger(EventIndexManager.class.getName()).log(
              Level.SEVERE, "Error updating Event index.", ex);
    }
  }

  @Override
  public SolrInputDocument convert(Event event) {

    // use production as a base
    Long productionId = event.getProduction().getProduction().getId();
    if (!productionCache.containsKey(productionId)) {
      SolrInputDocument productionDoc = productionIndexManager.convert(
              event.getProduction().getProduction());
      productionCache.put(productionId, productionDoc);
    }

    SolrInputDocument doc = new SolrInputDocument(
            new LinkedHashMap<>(productionCache.get(productionId)));

    doc.setField("id", String.valueOf(event.getId()));
    doc.setField("production_i", event.getProduction().getProduction().getId());
    doc.setField("season_i", event.getSeason().getId());

    if (event.getEventSerial() != null) {
      doc.setField("eventSerial_i", event.getEventSerial().getId());
      doc.setField("eventSerialName_s", event.getEventSerial().getName());
    }

    doc.setField("hasChildEvents_b", events.hasChildEvents(event));

    LocalDateTime dateTime = LocalDateTime.of(event.getDate(), event.getTime());
    doc.setField("date_dt", dateTime.format(dateFormatter));

    doc.setField("venue_i", event.getHall().getVenue().getId());
    doc.setField("venueName_s", event.getHall().getVenue().getName());
    doc.setField("venueSlug_s", event.getHall().getVenue().getSlug());
    doc.setField("city_s", event.getHall().getVenue().getCity());

    doc.setField("version_s", event.getProduction().getVersionName() == null
            || event.getProduction().getVersionName().isBlank()
            ? "deutsche Fassung" // TODO
            : event.getProduction().getVersionName());
    doc.setField("status_s", event.getStatus().toString());
    doc.setField("hidden_b", event.isHidden());
    doc.setField("reservable_b", event.isReservable());
    doc.setField("productionType_i",
            event.getProduction().getProduction().getProductionType().getId());
    doc.setField("productionTypeName_s",
            event.getProduction().getProduction().getProductionType().getName());

    List<SeatCategory> seats = capacityCalculator.getSeats(event);
    for (SeatCategory s : seats) {
      String categoryName = s.getName().replace(" ", "_");
      doc.setField("seats_available_" + categoryName + "_i", s.getSeatsAvailable());
      doc.setField("seats_taken_" + categoryName + "_i", s.getSeatsTaken());
    }

    return doc;
  }

  private SearchResult<GroupedProductionResult> convertProductionGroup(
          QueryResponse response, EventSearchQuery originalQuery) {

    GroupResponse groups = response.getGroupResponse();

    SearchResult<GroupedProductionResult> result = new SearchResult<>();
    result.setTotal(groups.getValues().getFirst().getNGroups());

    List<GroupedProductionResult> productionGroups = new LinkedList<>();
    for (Group group : groups.getValues().getFirst().getValues()) {
      GroupedProductionResult r = new GroupedProductionResult();
      r.setProduction(productions.get(Long.parseLong(group.getGroupValue())));
      r.setVenues(new LinkedList<>());
      r.setCities(new LinkedList<>());
      for (SolrDocument doc : group.getResult()) {
        r.getVenues().add(venues.get((Integer) doc.getFieldValue("venue_i")));
        r.getCities().add((String) doc.getFieldValue("city_s"));
      }

      r.setVenues(r.getVenues().stream().distinct().toList());
      r.setCities(r.getCities().stream().distinct().sorted(String.CASE_INSENSITIVE_ORDER).toList());
      productionGroups.add(r);
    }
    result.setItems(productionGroups);

    EventSearchQuery updatedEventSearchQuery = new EventSearchQuery();
    updateSearchQuery(response, originalQuery, updatedEventSearchQuery);
    updatedEventSearchQuery.setChildEvents(originalQuery.hasChildEvents());
    updatedEventSearchQuery.setMinDateTime(originalQuery.getMinDateTime());
    updatedEventSearchQuery.setMaxDateTime(originalQuery.getMaxDateTime());
    updatedEventSearchQuery.setStatus(originalQuery.getStatus());
    result.setSearchQuery(updatedEventSearchQuery);

    return result;
  }

  private void upsert(List<Event> eventList) throws IOException {
    try (SolrClient client = connect()) {
      client.add(collectionName, eventList.stream().map(p -> convert(p)).toList());
      client.commit(collectionName);
    } catch (SolrServerException ex) {
      throw new IOException(ex);
    }
  }

  private void delete(Long id) throws IOException {
    try (SolrClient client = connect()) {
      client.deleteById(collectionName, String.valueOf(id));
      client.commit(collectionName);
    } catch (SolrServerException ex) {
      throw new IOException(ex);
    }
  }

  private List<SearchFacet> getFacets(EventSearchQuery searchQuery) {

    ProductionMetaFieldFilter facetFilter = new ProductionMetaFieldFilter();
    facetFilter.setFacet(Boolean.TRUE);
    List<ProductionMetaField> facetList = metaFields.list(facetFilter).getItems();

    List<SearchFacet> searchFacets = new ArrayList<>();

    SearchFacet cityFacet = new SearchFacet();
    cityFacet.setName("city_s");
    cityFacet.setLabel("Ort");
    cityFacet.setFieldType(FieldType.TEXT);
    cityFacet.setSelected(searchQuery.getFacets().stream()
            .filter(i -> Objects.equals(i.getName(), "city_s"))
            .findFirst()
            .orElse(new SearchFacet())
            .getSelected());
    searchFacets.add(cityFacet);

    SearchFacet venueNameFacet = new SearchFacet();
    venueNameFacet.setName("venueName_s");
    venueNameFacet.setLabel("Veranstaltungsort");
    venueNameFacet.setFieldType(FieldType.TEXT);
    venueNameFacet.setSelected(searchQuery.getFacets().stream()
            .filter(i -> Objects.equals(i.getName(), "venueName_s"))
            .findFirst()
            .orElse(new SearchFacet())
            .getSelected());
    searchFacets.add(venueNameFacet);

    SearchFacet versionFacet = new SearchFacet();
    versionFacet.setName("version_s");
    versionFacet.setLabel("Sprachfassung");
    versionFacet.setFieldType(FieldType.TEXT);
    versionFacet.setSelected(searchQuery.getFacets().stream()
            .filter(i -> Objects.equals(i.getName(), "version_s"))
            .findFirst()
            .orElse(new SearchFacet())
            .getSelected());
    searchFacets.add(versionFacet);

    SearchFacet serialFacet = new SearchFacet();
    serialFacet.setName("eventSerialName_s");
    serialFacet.setLabel("Verabstaltungsreihe");
    serialFacet.setFieldType(FieldType.TEXT);
    serialFacet.setSelected(searchQuery.getFacets().stream()
            .filter(i -> Objects.equals(i.getName(), "eventSerialName_s"))
            .findFirst()
            .orElse(new SearchFacet())
            .getSelected());
    searchFacets.add(serialFacet);

    SearchFacet productionTypeFacet = new SearchFacet();
    productionTypeFacet.setName("productionTypeName_s");
    productionTypeFacet.setLabel("Format");
    productionTypeFacet.setFieldType(FieldType.TEXT);
    productionTypeFacet.setSelected(searchQuery.getFacets().stream()
            .filter(i -> Objects.equals(i.getName(), "productionTypeName_s"))
            .findFirst()
            .orElse(new SearchFacet())
            .getSelected());
    searchFacets.add(productionTypeFacet);

    for (ProductionMetaField f : facetList) {

      // get labels from database and add missing facets
      SearchFacet sf = new SearchFacet();
      sf.setName(toFacetName(f));
      sf.setLabel(f.getLabel());
      sf.setFieldType(f.getFieldType());
      sf.setSelected(searchQuery.getFacets().stream()
              .filter(i -> Objects.equals(i.getName(), toFacetName(f)))
              .findFirst()
              .orElse(new SearchFacet())
              .getSelected());
      searchFacets.add(sf);
    }

    return searchFacets;
  }

}
