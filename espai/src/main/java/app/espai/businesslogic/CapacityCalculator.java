/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Classes/Class.java to edit this template
 */
package app.espai.businesslogic;

import app.espai.dao.HallCapacities;
import app.espai.dao.ReservationTickets;
import app.espai.dao.Reservations;
import app.espai.dao.SeatCategories;
import app.espai.filter.HallCapacityFilter;
import app.espai.model.Event;
import app.espai.model.Hall;
import app.espai.model.HallCapacity;
import app.espai.model.ReservationStatus;
import app.espai.model.ReservationTicket;
import app.espai.model.SeatCategory;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import java.util.Collections;
import java.util.LinkedHashMap;
import java.util.LinkedList;
import java.util.List;
import java.util.Map;
import java.util.Optional;
import java.util.stream.Collectors;

/**
 *
 * @author rborowski
 */
@Named
@ApplicationScoped
public class CapacityCalculator {
  
  private static final List<ReservationStatus> ACTIVE_STATUSES = List.of(
        ReservationStatus.NEW,
        ReservationStatus.HOLD,
        ReservationStatus.CONFIRMED);

  @Inject
  private Reservations reservations;

  @Inject
  private ReservationTickets tickets;

  @Inject
  private SeatCategories seatCategories;

  @Inject
  private HallCapacities hallCapacities;

  public Map<Long, List<SeatCategory>> getSeats(List<Event> eventList) {

  if (eventList.isEmpty()) {
    return Map.of();
  }

  // sold tickets per event and seat category
  Map<Event, Map<SeatCategory, Integer>> sold =
          tickets.sumByEventAndCategory(eventList, ACTIVE_STATUSES);

  // get hall and hall capacity
  List<Hall> hallList = eventList.stream().map(Event::getHall).distinct().toList();

  HallCapacityFilter hallCapacityFilter = new HallCapacityFilter();
  hallCapacityFilter.setHalls(hallList);
  Map<Hall, List<HallCapacity>> hallCapacityMap = hallCapacities.list(hallCapacityFilter)
          .getItems().stream().collect(Collectors.groupingBy(HallCapacity::getHall));

  Map<Long, List<SeatCategory>> result = new LinkedHashMap<>();

  for (Event event : eventList) {

    Map<SeatCategory, Integer> soldTickets = sold.getOrDefault(event, Map.of());
    List<SeatCategory> eventSeats = new LinkedList<>();

    if (event.getParentEvent() == null) {

      for (HallCapacity hc : hallCapacityMap.getOrDefault(event.getHall(), List.of())) {
        SeatCategory currentSeatCategory = hc.getSeatCategory().duplicate();
        currentSeatCategory.setPartOfTotalCapacity(hc.isPartOfTotalCapacity());
        currentSeatCategory.setCapacity(Math.min(event.getCapacity(), hc.getCapacity()));

        int taken = soldTickets.getOrDefault(currentSeatCategory, 0);
        currentSeatCategory.setSeatsTaken(taken);
        currentSeatCategory.setSeatsAvailable(currentSeatCategory.getCapacity() - taken);

        eventSeats.add(currentSeatCategory);
      }

    } else {
      int totalSeatsTaken = soldTickets.values().stream()
              .mapToInt(Integer::intValue)
              .sum();

      SeatCategory commonSeatCategory = new SeatCategory();
      commonSeatCategory.setName("Teilnehmer:innen");
      commonSeatCategory.setCapacity(event.getCapacity());
      commonSeatCategory.setSeatsTaken(totalSeatsTaken);
      commonSeatCategory.setSeatsAvailable(event.getCapacity() - totalSeatsTaken);
      eventSeats.add(commonSeatCategory);
    }

    result.put(event.getId(), eventSeats);
  }

  return result;
}

  public List<SeatCategory> getSeats(Event event) {

    Map<Long, List<SeatCategory>> result = getSeats(List.of(event));
    if (result.get(event.getId()) == null) {
      return Collections.EMPTY_LIST;
    }

    return result.get(event.getId());
  }

  public List<String> checkCapacity(Event event, List<ReservationTicket> requestedTickets) {

    List<String> errors = new LinkedList<>();
    
    Optional<ReservationTicket> negativeTicket = 
            requestedTickets.stream().filter(t -> t.getAmount() < 0).findFirst();
    if (negativeTicket.isPresent()) {
      errors.add("Die Anzahl der Tickets darf nicht negativ sein.");
      return errors;
    }

    List<SeatCategory> seatStats = getSeats(event);
    Integer totalSeatsTaken = seatStats.stream()
            .collect(Collectors.summingInt(SeatCategory::getSeatsTaken));

    Integer totalSeatsRequested = requestedTickets.stream()
            .collect(Collectors.summingInt(ReservationTicket::getAmount));

    Integer totalSeats = totalSeatsTaken + totalSeatsRequested;

    // check if exceeds hall capacity
    if (event.getHall().getCapacity() < totalSeats) {
      errors.add("Die gewünschte Anzahl an Tickets übersteigt die Saalkapazität.");
      return errors;
    }

    if (event.getTicketLimit() != null && event.getTicketLimit() < totalSeats) {
      errors.add(String.format("Die Veranstaltung '%s' gibt es nur %s Plätze, davon sind %d Plätze bereits reserviert.",
              event.getProduction().getProduction().getTitle(),
              event.getCapacity(),
              totalSeatsTaken));
      return errors;
    }

    if (event.getParentEvent() == null) {
      Map<Long, Integer> seatsAvailable = seatStats.stream()
              .collect(Collectors.toMap(
                      SeatCategory::getId,
                      SeatCategory::getSeatsAvailable,
                      (s1, s2) -> s1 + s2));
      Map<Long, Integer> seatsRequested = requestedTickets.stream()
              .collect(Collectors.toMap(
                      t -> t.getSeatCategory().getId(),
                      ReservationTicket::getAmount,
                      (a1, a2) -> a1 + a2));

      for (Map.Entry<Long, Integer> sr : seatsRequested.entrySet()) {
        if (!seatsAvailable.containsKey(sr.getKey())) {
          errors.add(String.format(
                  "Die Platzkategorie existiert für die Veranstaltung '%s' nicht.",
                  event.getProduction().getProduction().getTitle()));
          continue;
        }

        if (seatsAvailable.get(sr.getKey()) < sr.getValue()) {
          errors.add(String.format(
                  "In der Platzkategorie sind leider nur %d Plätze verfügbar.",
                  seatsAvailable.get(sr.getKey())));
          continue;
        }
      }
    }

    return errors;
  }

}
